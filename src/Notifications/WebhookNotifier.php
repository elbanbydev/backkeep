<?php

declare(strict_types=1);

namespace Hifz\Notifications;

use Hifz\Models\Backup;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Facades\Http;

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
        $this->send(sprintf(
            'Hifz: backup %s completed (%s, stored on %s)',
            $backup->name,
            $backup->humanSize(),
            (string) $backup->destination,
        ));
    }

    public function failed(Backup $backup): void
    {
        $this->send(sprintf(
            'Hifz: backup %s FAILED: %s',
            $backup->name,
            (string) $backup->error,
        ));
    }

    public function send(string $text): void
    {
        $webhooks = $this->config->get('hifz.monitoring.webhooks', []);

        if (! is_array($webhooks)) {
            return;
        }

        foreach ($webhooks as $webhook) {
            if (! is_array($webhook)) {
                continue;
            }

            $url = $webhook['url'] ?? null;

            if (! is_string($url) || trim($url) === '') {
                continue;
            }

            $payload = match ((string) ($webhook['driver'] ?? 'slack')) {
                'telegram' => ['chat_id' => (string) ($webhook['chat_id'] ?? ''), 'text' => $text],
                'discord' => ['content' => $text],
                default => ['text' => $text],
            };

            try {
                Http::timeout(10)->post(trim($url), $payload);
            } catch (\Throwable) {
                // A webhook that fails is not a backup that fails.
            }
        }
    }
}
