<?php

declare(strict_types=1);

namespace HeritageApps\ErrorMonitor\Support;

use Illuminate\Database\QueryException;
use PDOException;
use Throwable;

/**
 * Recognises a short, self-healing infrastructure fault that is not worth an
 * alert email, currently Postgres refusing connections while it restarts after
 * a routine package upgrade.
 *
 * It decides only whether to skip the NOTIFICATION. The error is still
 * recorded in system_errors. To keep it from hiding anything real, a fault is
 * transient only when BOTH hold:
 *  - it is a database exception (QueryException or PDOException), and
 *  - its message contains one of the configured phrases, which are exact
 *    server messages for "come back in a moment" states.
 * Every other exception, and every other database error (bad SQL, missing
 * table, wrong credentials, a refused connection that is not a restart), is
 * left to alert as normal.
 */
final class TransientFaultAssessor
{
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
