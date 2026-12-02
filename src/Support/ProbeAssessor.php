<?php

declare(strict_types=1);

namespace HeritageApps\ErrorMonitor\Support;

use HeritageApps\ErrorMonitor\Models\SystemError;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Decides whether an error looks like an automated probe rather than a fault
 * someone actually experienced, so the alert can say so up front.
 *
 * This only ever ANNOTATES an alert. It never suppresses, delays, throttles or
 * re-routes one, and it must never be used to. A false positive costs a
 * mislabelled banner; a false negative costs nothing, so every rule below errs
 * towards returning null. Real user-facing faults, and faults from background
 * processes (which have no request or user either), must always read as real.
 *
 * An error is flagged only when ALL of these hold:
 *  - the exception is on the configured allowlist: types that a crafted request
 *    can trigger but ordinary use of a working page does not;
 *  - no user was signed in (a signed-in user hitting an error is never flagged);
 *  - it arrived as a burst: several occurrences within about a second or two (default
 *    window 3s), which one person retrying does not look like and a scanner
 *    sweeping a page does.
 *
 * The burst is measured from a short-lived cache entry per error fingerprint,
 * written as each occurrence is recorded, NOT from the stored row's lifetime.
 * The row accumulates across days, so a scanner that comes back for a second
 * burst would otherwise stop being recognised. If the cache is unavailable the
 * burst is simply unknown and the error reads as an ordinary one.
 */
final class ProbeAssessor
{
    /** How long a burst record is kept, so the alert job can still read it after queue delay. */
    private const RETAIN_SECONDS = 600;

    /**
     * Called by the recorder for every captured exception. Cheap for anything
     * not on the allowlist. Never throws.
     */
    public function noteOccurrence(string $exceptionClass, string $fingerprint, ?int $userId): void
    {
        try {
            if (! $this->enabled() || ! $this->isAllowlisted($exceptionClass)) {
                return;
            }

            $key = $this->key($fingerprint);

            if ($userId !== null) {
                // A signed-in user hit this, so whatever burst was building is not a clean probe.
                Cache::forget($key);

                return;
            }

            $now = now()->getTimestamp();
            $burst = Cache::get($key);

            if (is_array($burst) && isset($burst['first'], $burst['count']) && ($now - (int) $burst['first']) <= $this->windowSeconds()) {
                $burst['count'] = (int) $burst['count'] + 1;
                $burst['last'] = $now;
            } else {
                $burst = ['first' => $now, 'last' => $now, 'count' => 1];
            }

            Cache::put($key, $burst, self::RETAIN_SECONDS);
        } catch (Throwable) {
            // Annotation is best-effort and must never affect error recording.
        }
    }

    /**
     * @return string|null Plain-language evidence if it looks like a probe, null otherwise.
     */
    public function assess(SystemError $error): ?string
    {
        if (! $this->enabled() || ! $this->isAllowlisted($error->exception_class)) {
            return null;
        }

        if ($error->user_id !== null) {
            return null;
        }

        try {
            $burst = Cache::get($this->key($error->fingerprint));
        } catch (Throwable) {
            return null;
        }

        if (! is_array($burst) || ! isset($burst['first'], $burst['last'], $burst['count'])) {
            return null;
        }

        $count = (int) $burst['count'];
        $span = max(0, (int) $burst['last'] - (int) $burst['first']);

        if ($count < $this->minOccurrences() || $span > $this->windowSeconds()) {
            return null;
        }

        return sprintf(
            '%d occurrences within %d second(s), no signed-in user, and an exception that normal use of a working page does not produce.',
            $count,
            $span
        );
    }

    private function enabled(): bool
    {
        return (bool) config('error-monitor.probe_detection.enabled', true);
    }

    private function isAllowlisted(?string $exceptionClass): bool
    {
        if ($exceptionClass === null) {
            return false;
        }

        $allowlist = array_map(
            fn (string $class): string => ltrim($class, '\\'),
            (array) config('error-monitor.probe_detection.exceptions', [])
        );

        return in_array(ltrim($exceptionClass, '\\'), $allowlist, true);
    }

    private function minOccurrences(): int
    {
        return max(2, (int) config('error-monitor.probe_detection.min_occurrences', 3));
    }

    private function windowSeconds(): int
    {
        return max(0, (int) config('error-monitor.probe_detection.window_seconds', 3));
    }

    private function key(string $fingerprint): string
    {
        return 'error-monitor:burst:'.$fingerprint;
    }
}
