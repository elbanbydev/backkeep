<?php

declare(strict_types=1);

namespace Backkeep\Notifications;

use Backkeep\Models\Backup;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Sends backup events to Slack, Discord, Telegram or any URL that accepts a
 * JSON body.
 *
 * Mail is the right channel for a weekly summary and the wrong one at 3am: a
 * webhook reaches the phone that is already in someone's hand.
 */
final class WebhookNotifier
{
    public function __construct(private readonly Repository $config) {}

    public function completed(Backup $backup): void
    {
        $text = sprintf(
            'Backkeep: backup %s completed (%s, stored on %s)',
            $backup->name,
            $backup->humanSize(),
            (string) $backup->destination,
        );

        if ($backup->error !== null && $backup->error !== '') {
            $text .= ' WARNING: '.$backup->error;
        }

        $this->send($text);
    }

    public function failed(Backup $backup): void
    {
        $this->send(sprintf(
            'Backkeep: backup %s FAILED: %s',
            $backup->name,
            (string) $backup->error,
        ));
    }

    /**
     * @return list<array{driver:string, ok:bool, detail:string}> what each configured webhook answered
     */
    public function send(string $text): array
    {
        $results = [];

        $webhooks = $this->config->get('backkeep.monitoring.webhooks', []);

        if (! is_array($webhooks)) {
            return [];
        }

        foreach ($webhooks as $webhook) {
            if (! is_array($webhook)) {
                continue;
            }

            $url = $webhook['url'] ?? null;

            if (! is_string($url) || trim($url) === '') {
                continue;
            }

            $driver = (string) ($webhook['driver'] ?? 'slack');

            // Discord rejects a message over 2000 characters and Telegram over 4096,
            // and a long error message is exactly what a failed backup sends.
            $payload = match ($driver) {
                'telegram' => ['chat_id' => (string) ($webhook['chat_id'] ?? ''), 'text' => mb_substr($text, 0, 4000)],
                'discord' => ['content' => mb_substr($text, 0, 1900)],
                default => ['text' => $text],
            };

            try {
                $response = Http::timeout(10)->post(trim($url), $payload);

                if ($response->failed()) {
                    Log::warning(sprintf('Backkeep: the %s webhook answered HTTP %d, so the message was not delivered.', $driver, $response->status()));
                }

                $results[] = ['driver' => $driver, 'ok' => $response->successful(), 'detail' => 'HTTP '.$response->status()];
            } catch (\Throwable $exception) {
                // The URL is the secret (a Slack token sits in it), so it never reaches a log or a console.
                $reason = str_replace(trim($url), '[webhook url]', $exception->getMessage());

                // A webhook that fails is not a backup that fails, but it should not fail silently either.
                Log::warning(sprintf('Backkeep: the %s webhook could not be reached: %s', $driver, $reason));
                $results[] = ['driver' => $driver, 'ok' => false, 'detail' => $reason];
            }
        }

        return $results;
    }
}
