<?php

declare(strict_types=1);

use HeritageApps\ErrorMonitor\Models\SystemError;
use HeritageApps\ErrorMonitor\Support\ProbeAssessor;
use Livewire\Features\SupportFileUploads\MissingFileUploadsTraitException;

/**
 * The assessor only annotates. These tests pin down the real requirement: a
 * genuine fault (signed-in user, background job, slow-burn repeat, any other
 * exception type) must never be labelled as a probe.
 */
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

it('flags an unauthenticated burst of an allowlisted exception', function () {
    $evidence = (new ProbeAssessor)->assess(errorRow());

    expect($evidence)->toBeString()->toContain('4 occurrences');
});

it('never flags an error from a signed-in user', function () {
    expect((new ProbeAssessor)->assess(errorRow(['user_id' => 42])))->toBeNull();
});

it('never flags a single occurrence', function () {
    expect((new ProbeAssessor)->assess(errorRow(['occurrences' => 1, 'last_seen_at' => '2026-11-29 19:03:04'])))->toBeNull();
});

it('never flags a below-threshold retry', function () {
    expect((new ProbeAssessor)->assess(errorRow(['occurrences' => 2])))->toBeNull();
});

it('never flags repeats spread over a longer period', function () {
    $row = errorRow(['occurrences' => 50, 'last_seen_at' => '2026-11-29 19:30:00']);

    expect((new ProbeAssessor)->assess($row))->toBeNull();
});

it('never flags other exception types, even as an unauthenticated burst', function (string $class) {
    // e.g. a failing queue job or scheduled task: no user, many occurrences, genuinely broken.
    expect((new ProbeAssessor)->assess(errorRow(['exception_class' => $class])))->toBeNull();
})->with([
    RuntimeException::class,
    InvalidArgumentException::class,
    Illuminate\Database\QueryException::class,
    Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class,
]);

it('never flags when detection is disabled', function () {
    config(['error-monitor.probe_detection.enabled' => false]);

    expect((new ProbeAssessor)->assess(errorRow()))->toBeNull();
});

it('flags nothing when the allowlist is empty', function () {
    config(['error-monitor.probe_detection.exceptions' => []]);

    expect((new ProbeAssessor)->assess(errorRow()))->toBeNull();
});

it('does not flag when timestamps are missing', function () {
    expect((new ProbeAssessor)->assess(errorRow(['first_seen_at' => null])))->toBeNull();
});

it('honours the configured thresholds', function () {
    config(['error-monitor.probe_detection.min_occurrences' => 5]);

    expect((new ProbeAssessor)->assess(errorRow(['occurrences' => 4])))->toBeNull();
    expect((new ProbeAssessor)->assess(errorRow(['occurrences' => 5])))->toBeString();
});
