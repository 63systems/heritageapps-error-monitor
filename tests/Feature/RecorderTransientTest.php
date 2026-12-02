<?php

declare(strict_types=1);

use HeritageApps\ErrorMonitor\Jobs\AnalyzeAndNotifySystemErrorJob;
use HeritageApps\ErrorMonitor\Models\SystemError;
use HeritageApps\ErrorMonitor\Services\SystemErrorRecorder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Cache::flush();
    Queue::fake();
    (include __DIR__.'/../../database/migrations/landlord/2026_08_27_100001_create_system_errors_table.php')->up();
});

afterEach(fn () => Carbon::setTestNow());

/** Same throw site every time, so occurrences share one fingerprint as in production. */
function startupFault(): Throwable
{
    return new QueryException('pgsql', 'select 1', [], new PDOException('FATAL: the database system is starting up'));
}

function recordAt(string $at, ?Closure $make = null): void
{
    Carbon::setTestNow($at);
    app(SystemErrorRecorder::class)->record(($make ?? startupFault(...))(), null);
}

it('records a brief restart but sends no alert', function () {
    recordAt('2026-12-02 03:00:00');
    recordAt('2026-12-02 03:00:20');

    expect(SystemError::query()->firstOrFail()->occurrences)->toBe(2);
    Queue::assertNothingPushed();
});

it('alerts when the restart episode does not end', function () {
    foreach (range(0, 11) as $minute) {
        recordAt(Carbon::parse('2026-12-02 03:00:00')->addMinutes($minute)->toDateTimeString());
    }

    expect(SystemError::query()->firstOrFail()->occurrences)->toBe(12);
    Queue::assertPushed(AnalyzeAndNotifySystemErrorJob::class, 1);
});

it('alerts straight away for any other database error', function () {
    recordAt('2026-12-02 03:00:00', fn () => new QueryException('pgsql', 'select 1', [], new PDOException('SQLSTATE[08006] connection refused')));

    Queue::assertPushed(AnalyzeAndNotifySystemErrorJob::class, 1);
});
