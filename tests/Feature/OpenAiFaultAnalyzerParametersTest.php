<?php

declare(strict_types=1);

use HeritageApps\ErrorMonitor\Models\SystemError;
use HeritageApps\ErrorMonitor\Services\OpenAiFaultAnalyzer;
use Illuminate\Support\Facades\Http;

function analyzeWithModel(string $model): void
{
    config([
        'error-monitor.openai.key' => 'test-key',
        'error-monitor.openai.model' => $model,
        'error-monitor.openai.reasoning_effort' => 'none',
    ]);

    Http::fake(['api.openai.com/*' => Http::response(['choices' => [['message' => ['content' => 'cause']]]])]);

    (new OpenAiFaultAnalyzer())->analyze(new SystemError([
        'exception_class' => RuntimeException::class,
        'message' => 'boom',
        'file' => '/nowhere.php',
        'line' => 1,
        'trace' => '#0 {main}',
    ]));
}

it('sends max_tokens to standard models', function (): void {
    analyzeWithModel('gpt-4o-mini');

    Http::assertSent(fn ($request) => $request['max_tokens'] === 800
        && ! isset($request['max_completion_tokens'], $request['reasoning_effort']));
});

it('sends max_completion_tokens and reasoning effort to gpt-6 models', function (): void {
    analyzeWithModel('gpt-6-luna');

    Http::assertSent(fn ($request) => $request['max_completion_tokens'] === 2000
        && $request['reasoning_effort'] === 'none'
        && ! isset($request['max_tokens']));
});
