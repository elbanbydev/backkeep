<?php

declare(strict_types=1);

use Backkeep\Notifications\WebhookNotifier;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

it('sends the payload each service expects', function (): void {
    Http::fake();
    config()->set('backkeep.monitoring.webhooks', [
        ['driver' => 'slack', 'url' => 'https://hooks.example/slack'],
        ['driver' => 'discord', 'url' => 'https://hooks.example/discord'],
        ['driver' => 'telegram', 'url' => 'https://hooks.example/telegram', 'chat_id' => '42'],
    ]);

    app(WebhookNotifier::class)->send('hello');

    Http::assertSent(fn (Request $r) => $r->url() === 'https://hooks.example/slack' && $r->data() === ['text' => 'hello']);
    Http::assertSent(fn (Request $r) => $r->url() === 'https://hooks.example/discord' && $r->data() === ['content' => 'hello']);
    Http::assertSent(fn (Request $r) => $r->url() === 'https://hooks.example/telegram' && $r->data() === ['chat_id' => '42', 'text' => 'hello']);
});

it('cuts a long message to what Discord and Telegram accept', function (): void {
    Http::fake();
    config()->set('backkeep.monitoring.webhooks', [
        ['driver' => 'discord', 'url' => 'https://hooks.example/discord'],
        ['driver' => 'telegram', 'url' => 'https://hooks.example/telegram', 'chat_id' => '1'],
    ]);

    app(WebhookNotifier::class)->send(str_repeat('é', 5000));

    Http::assertSent(fn (Request $r) => str_contains($r->url(), 'discord') && mb_strlen((string) $r->data()['content']) <= 2000);
    Http::assertSent(fn (Request $r) => str_contains($r->url(), 'telegram') && mb_strlen((string) $r->data()['text']) <= 4096);
});

it('reports a webhook that answers with an error, and keeps the URL out of the result', function (): void {
    Http::fake(['https://hooks.example/bad' => Http::response('no', 400)]);
    config()->set('backkeep.monitoring.webhooks', [['driver' => 'slack', 'url' => 'https://hooks.example/bad']]);

    $results = app(WebhookNotifier::class)->send('x');

    expect($results)->toBe([['driver' => 'slack', 'ok' => false, 'detail' => 'HTTP 400']]);
});

it('does not leak the webhook URL when it cannot be reached', function (): void {
    Http::fake(fn () => throw new RuntimeException('cURL error for https://hooks.example/secret-token'));
    config()->set('backkeep.monitoring.webhooks', [['driver' => 'slack', 'url' => 'https://hooks.example/secret-token']]);

    $results = app(WebhookNotifier::class)->send('x');

    expect($results[0]['ok'])->toBeFalse()
        ->and($results[0]['detail'])->not->toContain('secret-token');
});
