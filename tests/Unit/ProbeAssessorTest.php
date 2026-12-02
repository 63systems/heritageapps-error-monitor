<?php

declare(strict_types=1);

use HeritageApps\ErrorMonitor\Models\SystemError;
use HeritageApps\ErrorMonitor\Support\ProbeAssessor;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Livewire\Features\SupportFileUploads\MissingFileUploadsTraitException;

/**
 * The assessor only annotates. These tests pin down the real requirement: a
 * genuine fault (signed-in user, background job, slow trickle, any other
 * exception type) must never be labelled as a probe, and a scanner that
 * returns days later must still be recognised.
 */
beforeEach(function () {
    Cache::flush();
    Carbon::setTestNow('2026-11-29 19:03:04');
});

afterEach(fn () => Carbon::setTestNow());

function errorRow(array $overrides = []): SystemError
{
    return new SystemError(array_merge([
        'fingerprint' => 'ABC1234567',
        'exception_class' => MissingFileUploadsTraitException::class,
        'message' => 'Cannot handle file upload without [Livewire\WithFileUploads] trait on the [toast-notifications] component class.',
        'occurrences' => 4,
        'user_id' => null,
        'first_seen_at' => '2026-11-29 19:03:04',
        'last_seen_at' => '2026-11-29 19:03:05',
    ], $overrides));
}

/** Record $count occurrences, $gap seconds apart, as the recorder would. */
function noteHits(int $count, int $gap = 0, ?string $class = null, ?int $userId = null, string $fingerprint = 'ABC1234567'): void
{
    $assessor = new ProbeAssessor;

    for ($i = 0; $i < $count; $i++) {
        $assessor->noteOccurrence($class ?? MissingFileUploadsTraitException::class, $fingerprint, $userId);

        if ($gap > 0) {
            Carbon::setTestNow(now()->addSeconds($gap));
        }
    }
}

it('flags an unauthenticated burst of an allowlisted exception', function () {
    noteHits(4);

    expect((new ProbeAssessor)->assess(errorRow()))->toBeString()->toContain('4 occurrences');
});

it('flags a second burst even when the stored error row spans days', function () {
    noteHits(4);
    Carbon::setTestNow('2026-12-02 05:34:10');
    noteHits(4);

    // The row now covers three days and 19 occurrences, as in production.
    $row = errorRow(['occurrences' => 19, 'last_seen_at' => '2026-12-02 05:34:12']);

    expect((new ProbeAssessor)->assess($row))->toBeString()->toContain('4 occurrences');
});

it('never flags an error with no recorded burst', function () {
    expect((new ProbeAssessor)->assess(errorRow()))->toBeNull();
});

it('never flags an error from a signed-in user', function () {
    noteHits(4);

    expect((new ProbeAssessor)->assess(errorRow(['user_id' => 42])))->toBeNull();
});

it('never flags a burst that a signed-in user was part of', function () {
    noteHits(3);
    noteHits(1, 0, userId: 42);
    noteHits(1);

    expect((new ProbeAssessor)->assess(errorRow()))->toBeNull();
});

it('never flags a single occurrence or a below-threshold retry', function (int $count) {
    noteHits($count);

    expect((new ProbeAssessor)->assess(errorRow()))->toBeNull();
})->with([1, 2]);

it('never flags a slow trickle of the same error', function (int $gap) {
    noteHits(30, gap: $gap);

    expect((new ProbeAssessor)->assess(errorRow(['occurrences' => 30])))->toBeNull();
})->with([2, 5, 60]);

it('never flags other exception types, even as an unauthenticated burst', function (string $class) {
    // e.g. a failing queue job or scheduled task: no user, many occurrences, genuinely broken.
    noteHits(10, class: $class);

    expect((new ProbeAssessor)->assess(errorRow(['exception_class' => $class])))->toBeNull();
})->with([
    RuntimeException::class,
    InvalidArgumentException::class,
    Illuminate\Database\QueryException::class,
    Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class,
]);

it('never flags when detection is disabled', function () {
    noteHits(4);
    config(['error-monitor.probe_detection.enabled' => false]);

    expect((new ProbeAssessor)->assess(errorRow()))->toBeNull();
});

it('flags nothing when the allowlist is empty', function () {
    config(['error-monitor.probe_detection.exceptions' => []]);
    noteHits(4);

    expect((new ProbeAssessor)->assess(errorRow()))->toBeNull();
});

it('keeps bursts of different errors separate', function () {
    noteHits(2);
    noteHits(2, fingerprint: 'OTHER00000');

    expect((new ProbeAssessor)->assess(errorRow()))->toBeNull();
    expect((new ProbeAssessor)->assess(errorRow(['fingerprint' => 'OTHER00000'])))->toBeNull();
});

it('honours the configured thresholds', function () {
    config(['error-monitor.probe_detection.min_occurrences' => 5]);
    noteHits(4);

    expect((new ProbeAssessor)->assess(errorRow()))->toBeNull();

    noteHits(1);

    expect((new ProbeAssessor)->assess(errorRow()))->toBeString();
});

it('reads an error as ordinary, not as a probe, if the cache is unavailable', function () {
    noteHits(4);
    Cache::shouldReceive('get')->andThrow(new RuntimeException('cache down'));

    expect((new ProbeAssessor)->assess(errorRow()))->toBeNull();
});

it('never lets a cache failure break recording', function () {
    Cache::shouldReceive('get')->andThrow(new RuntimeException('cache down'));
    Cache::shouldReceive('put')->andThrow(new RuntimeException('cache down'));

    (new ProbeAssessor)->noteOccurrence(MissingFileUploadsTraitException::class, 'ABC1234567', null);

    expect(true)->toBeTrue();
});
