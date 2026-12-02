<?php

declare(strict_types=1);

namespace HeritageApps\ErrorMonitor\Support;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use PDOException;
use Throwable;

/**
 * Recognises a short, self-healing infrastructure fault that is not worth an
 * alert email, currently Postgres refusing connections while it restarts after
 * a routine package upgrade.
 *
 * It decides only whether to skip the NOTIFICATION. The error is still
 * recorded in system_errors, and an episode that lasts longer than
 * persist_minutes alerts anyway (see shouldSuppressAlert). To keep it from
 * hiding anything real, a fault is transient only when BOTH hold:
 *  - it is a database exception (QueryException or PDOException), and
 *  - its message contains one of the configured phrases, which are exact
 *    server messages for "come back in a moment" states.
 * Every other exception, and every other database error (bad SQL, missing
 * table, wrong credentials, a refused connection that is not a restart), is
 * left to alert as normal.
 */
final class TransientFaultAssessor
{
    /** How long an episode record is kept after its last occurrence. */
    private const RETAIN_SECONDS = 3600;

    /**
     * Whether the alert for this occurrence should be skipped.
     *
     * A transient fault is only quiet while it is genuinely brief. Occurrences
     * that keep arriving form one episode (each within episode_gap_seconds of
     * the last), and once an episode has lasted persist_minutes it is no longer
     * treated as self-healing: the alert goes out as normal, so a restart that
     * never completes cannot stay silent. Any doubt, including the cache being
     * unavailable, means alert.
     */
    public function shouldSuppressAlert(Throwable $e, string $fingerprint): bool
    {
        if (! $this->isTransient($e)) {
            return false;
        }

        $config = (array) config('error-monitor.transient_faults', []);
        $persistSeconds = max(0, (int) ($config['persist_minutes'] ?? 10)) * 60;
        $gapSeconds = max(1, (int) ($config['episode_gap_seconds'] ?? 120));

        try {
            $key = 'error-monitor:transient:'.$fingerprint;
            $now = now()->getTimestamp();
            $episode = Cache::get($key);

            if (! is_array($episode) || ! isset($episode['first'], $episode['last']) || ($now - (int) $episode['last']) > $gapSeconds) {
                $episode = ['first' => $now, 'last' => $now];
            } else {
                $episode['last'] = $now;
            }

            Cache::put($key, $episode, self::RETAIN_SECONDS);

            return ($now - (int) $episode['first']) < $persistSeconds;
        } catch (Throwable) {
            return false;
        }
    }

    public function isTransient(Throwable $e): bool
    {
        $config = (array) config('error-monitor.transient_faults', []);

        if (! ($config['enabled'] ?? true)) {
            return false;
        }

        if (! $e instanceof QueryException && ! $e instanceof PDOException) {
            return false;
        }

        foreach ((array) ($config['phrases'] ?? []) as $phrase) {
            if (is_string($phrase) && $phrase !== '' && stripos($e->getMessage(), $phrase) !== false) {
                return true;
            }
        }

        return false;
    }
}
