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
