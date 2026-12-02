<?php

declare(strict_types=1);

use HeritageApps\ErrorMonitor\Jobs\AnalyzeAndNotifySystemErrorJob;
use HeritageApps\ErrorMonitor\Models\SystemError;
use HeritageApps\ErrorMonitor\Services\SystemErrorRecorder;
use HeritageApps\ErrorMonitor\Support\ProbeAssessor;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Livewire\Features\SupportFileUploads\MissingFileUploadsTraitException;

beforeEach(function () {
    Cache::flush();
    Queue::fake();
    (include __DIR__.'/../../database/migrations/landlord/2026_08_27_100001_create_system_errors_table.php')->up();
});

afterEach(fn () => Carbon::setTestNow());

/** One exception thrown from one place, so every occurrence shares a fingerprint like production. */
function probeException(): Throwable
{
    return new MissingFileUploadsTraitException('toast-notifications');
}

function recordHits(int $count, string $at, ?Closure $make = null): void
{
    Carbon::setTestNow($at);

    foreach (range(1, $count) as $_) {
        $e = $make ? $make() : probeException();
        app(SystemErrorRecorder::class)->record($e, null);
    }
}

it('recognises a scanner returning for a second burst on the same stored error', function () {
    recordHits(4, '2026-11-29 19:03:04');
    recordHits(4, '2026-12-02 05:34:10');

    $row = SystemError::query()->firstOrFail();

    expect($row->occurrences)->toBe(8);
    expect((new ProbeAssessor)->assess($row))->toBeString();
});

it('still alerts for a probe: the alert job is dispatched as normal', function () {
    recordHits(4, '2026-11-29 19:03:04');

    Queue::assertPushed(AnalyzeAndNotifySystemErrorJob::class, 1);
});

it('does not call a slow trickle of the same error a probe', function () {
    foreach (range(0, 11) as $i) {
        recordHits(1, Carbon::parse('2026-11-29 19:03:04')->addSeconds($i * 5)->toDateTimeString());
    }

    expect((new ProbeAssessor)->assess(SystemError::query()->firstOrFail()))->toBeNull();
});

it('does not call another exception type a probe, however fast it repeats', function () {
    recordHits(10, '2026-11-29 19:03:04', fn () => new RuntimeException('boom'));

    expect((new ProbeAssessor)->assess(SystemError::query()->firstOrFail()))->toBeNull();
});
