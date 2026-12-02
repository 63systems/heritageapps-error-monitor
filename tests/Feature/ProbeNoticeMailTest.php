<?php

declare(strict_types=1);

use HeritageApps\ErrorMonitor\Mail\SystemErrorMail;
use HeritageApps\ErrorMonitor\Models\SystemError;
use HeritageApps\ErrorMonitor\Services\MailErrorNotifier;
use HeritageApps\ErrorMonitor\Support\ProbeAssessor;
use Illuminate\Support\Facades\Mail;
use Livewire\Features\SupportFileUploads\MissingFileUploadsTraitException;

function mailRow(array $overrides = []): SystemError
{
    return new SystemError(array_merge([
        'fingerprint' => 'ABC1234567',
        'exception_class' => MissingFileUploadsTraitException::class,
        'message' => 'Cannot handle file upload',
        'file' => '/app/vendor/livewire/SupportFileUploads.php',
        'line' => 28,
        'trace' => '#0 {main}',
        'occurrences' => 4,
        'user_id' => null,
        'first_seen_at' => '2026-11-29 19:03:04',
        'last_seen_at' => '2026-11-29 19:03:05',
    ], $overrides));
}

function noteBurst(int $count = 4, string $class = MissingFileUploadsTraitException::class, ?int $userId = null): void
{
    foreach (range(1, $count) as $_) {
        (new ProbeAssessor)->noteOccurrence($class, 'ABC1234567', $userId);
    }
}

it('puts the probe notice up front for a probable probe, with the full error still present', function () {
    noteBurst();
    $mail = new SystemErrorMail(mailRow(), 'AI analysis text');

    $mail->assertHasSubject('[TestApp] Repeated error: MissingFileUploadsTraitException (possible automated probe)');
    $mail->assertSeeInHtml('Possible automated probe');
    $mail->assertSeeInHtml('treat it as genuine');
    $mail->assertSeeInHtml('Cannot handle file upload');
    $mail->assertSeeInHtml('AI analysis text');
    $mail->assertSeeInHtml('#0 {main}');
});

it('leaves the subject and body untouched for a genuine error', function (array $overrides, string $subject) {
    noteBurst(4, $overrides['exception_class'] ?? MissingFileUploadsTraitException::class, $overrides['user_id'] ?? null);
    $mail = new SystemErrorMail(mailRow($overrides), null);

    $mail->assertHasSubject($subject);
    $mail->assertDontSeeInHtml('Possible automated probe');
})->with([
    'signed-in user' => [
        ['user_id' => 7],
        '[TestApp] Repeated error: MissingFileUploadsTraitException',
    ],
    'background failure' => [
        ['exception_class' => RuntimeException::class],
        '[TestApp] Repeated error: RuntimeException',
    ],
]);

it('still sends the alert to recipients when it looks like a probe', function () {
    Mail::fake();
    noteBurst();

    app(MailErrorNotifier::class)->notify(mailRow(), null);

    Mail::assertSent(SystemErrorMail::class, fn ($mail) => $mail->hasTo('owner@example.test'));
});

beforeEach(fn () => Illuminate\Support\Facades\Cache::flush());
