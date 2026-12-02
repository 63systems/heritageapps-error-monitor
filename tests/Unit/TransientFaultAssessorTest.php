<?php

declare(strict_types=1);

use HeritageApps\ErrorMonitor\Support\TransientFaultAssessor;
use Illuminate\Database\QueryException;

function dbError(string $message): QueryException
{
    return new QueryException('pgsql', 'select 1', [], new PDOException($message));
}

it('treats a Postgres restart as transient', function () {
    $e = dbError('SQLSTATE[08006] [7] connection to server at "127.0.0.1", port 5432 failed: FATAL: the database system is starting up');

    expect((new TransientFaultAssessor)->isTransient($e))->toBeTrue();
});

it('never treats other database errors as transient', function (string $message) {
    expect((new TransientFaultAssessor)->isTransient(dbError($message)))->toBeFalse();
})->with([
    'connection refused' => 'SQLSTATE[08006] [7] connection to server at "127.0.0.1", port 5432 failed: Connection refused',
    'too many connections' => 'SQLSTATE[08006] [7] FATAL: sorry, too many clients already',
    'bad credentials' => 'SQLSTATE[08006] [7] FATAL: password authentication failed for user "forge"',
    'missing table' => 'SQLSTATE[42P01]: Undefined table: 7 ERROR: relation "cache" does not exist',
    'syntax error' => 'SQLSTATE[42601]: Syntax error: 7 ERROR: syntax error at or near "selec"',
]);

it('never treats a non database exception as transient even with the same words', function () {
    expect((new TransientFaultAssessor)->isTransient(new RuntimeException('the database system is starting up')))->toBeFalse();
});

it('can be switched off', function () {
    config(['error-monitor.transient_faults.enabled' => false]);

    expect((new TransientFaultAssessor)->isTransient(dbError('FATAL: the database system is starting up')))->toBeFalse();
});

/*
 * Escalation: a "starting up" fault is only quiet while it is brief. A restart
 * that never completes must alert, and any doubt must alert.
 */
const STARTUP = 'SQLSTATE[08006] [7] FATAL: the database system is starting up';

beforeEach(function () {
    Illuminate\Support\Facades\Cache::flush();
    Illuminate\Support\Carbon::setTestNow('2026-12-02 03:00:00');
});

afterEach(fn () => Illuminate\Support\Carbon::setTestNow());

function suppress(string $fingerprint = 'DB00000001', string $message = STARTUP): bool
{
    return (new TransientFaultAssessor)->shouldSuppressAlert(dbError($message), $fingerprint);
}

it('suppresses a brief restart', function () {
    expect(suppress())->toBeTrue();

    Illuminate\Support\Carbon::setTestNow(now()->addSeconds(30));

    expect(suppress())->toBeTrue();
});

it('alerts once a restart episode has lasted longer than the persist window', function () {
    $results = [];

    foreach (range(0, 12) as $minute) {
        Illuminate\Support\Carbon::setTestNow(Illuminate\Support\Carbon::parse('2026-12-02 03:00:00')->addMinutes($minute));
        $results[$minute] = suppress();
    }

    expect($results[0])->toBeTrue()
        ->and($results[9])->toBeTrue()
        ->and($results[10])->toBeFalse()
        ->and($results[12])->toBeFalse();
});

it('treats a later restart as a fresh episode', function () {
    foreach (range(0, 12) as $minute) {
        Illuminate\Support\Carbon::setTestNow(Illuminate\Support\Carbon::parse('2026-12-02 03:00:00')->addMinutes($minute));
        suppress();
    }

    Illuminate\Support\Carbon::setTestNow('2026-12-09 03:00:00');

    expect(suppress())->toBeTrue();
});

it('never suppresses anything that is not a startup message', function (string $message) {
    expect(suppress(message: $message))->toBeFalse();
})->with([
    'connection refused' => 'SQLSTATE[08006] [7] connection to server failed: Connection refused',
    'bad credentials' => 'SQLSTATE[08006] [7] FATAL: password authentication failed for user "forge"',
]);

it('alerts when it cannot tell how long the fault has lasted', function () {
    Illuminate\Support\Facades\Cache::shouldReceive('get')->andThrow(new RuntimeException('cache down'));

    expect(suppress())->toBeFalse();
});

it('does not suppress when switched off', function () {
    config(['error-monitor.transient_faults.enabled' => false]);

    expect(suppress())->toBeFalse();
});
