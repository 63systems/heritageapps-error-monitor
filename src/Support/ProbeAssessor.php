<?php

declare(strict_types=1);

namespace HeritageApps\ErrorMonitor\Support;

use HeritageApps\ErrorMonitor\Models\SystemError;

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
 *  - it arrived as a burst: several occurrences within a few seconds, which one
 *    person retrying does not look like and a scanner sweeping a page does.
 */
final class ProbeAssessor
{
    /**
     * @return string|null Plain-language evidence if it looks like a probe, null otherwise.
     */
    public function assess(SystemError $error): ?string
    {
        $config = (array) config('error-monitor.probe_detection', []);

        if (! ($config['enabled'] ?? true)) {
            return null;
        }

        $allowlist = array_map(
            fn (string $class): string => ltrim($class, '\\'),
            (array) ($config['exceptions'] ?? [])
        );

        if (! in_array(ltrim($error->exception_class, '\\'), $allowlist, true)) {
            return null;
        }

        if ($error->user_id !== null) {
            return null;
        }

        if ($error->first_seen_at === null || $error->last_seen_at === null) {
            return null;
        }

        $minOccurrences = max(2, (int) ($config['min_occurrences'] ?? 3));
        $windowSeconds = max(0, (int) ($config['window_seconds'] ?? 10));

        if ($error->occurrences < $minOccurrences) {
            return null;
        }

        $span = $error->first_seen_at->diffInSeconds($error->last_seen_at, true);

        if ($span > $windowSeconds) {
            return null;
        }

        return sprintf(
            '%d occurrences within %d second(s), no signed-in user, and an exception that normal use of a working page does not produce.',
            $error->occurrences,
            (int) ceil($span)
        );
    }
}
