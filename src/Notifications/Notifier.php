<?php

declare(strict_types=1);

namespace Backkeep\Notifications;

use Backkeep\Models\Backup;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Support\Facades\URL;

/**
 * Plain mail through the application's own mailer.
 *
 * A notification is never allowed to fail a backup: if the mail server is
 * down, the backup still succeeded and the log says the mail did not go out.
 */
final class Notifier
{
    public function __construct(
        private readonly Repository $config,
        private readonly Mailer $mailer,
        private readonly WebhookNotifier $webhooks,
    ) {}

    public function completed(Backup $backup): void
    {
        $this->webhooks->completed($backup);

        if (! $this->enabled() || ! (bool) $this->config->get('backkeep.notifications.mail.on_success', true)) {
            return;
        }

        $lines = [
            'Backkeep finished a backup.',
            '',
            'Name: '.$backup->name,
            'Type: '.$backup->type->value,
            'Environment: '.($backup->environment ?? 'unknown'),
            'Size: '.$backup->humanSize(),
            'Took: '.$backup->humanDuration(),
            'Stored on: '.($backup->destination ?? 'unknown'),
            'Location: '.($backup->path ?? 'unknown'),
        ];

        if ($backup->error !== null && $backup->error !== '') {
            $lines[] = 'Warning: '.$backup->error;
        }

        if ((bool) $this->config->get('backkeep.notifications.mail.include_download_links', true)) {
            $links = $this->links($backup);

            if ($links !== []) {
                $lines[] = '';
                $lines[] = 'Download:';
                foreach ($links as $link) {
                    $lines[] = $link;
                }
            }
        }

        $this->send('Backkeep: backup '.$backup->name.' succeeded', implode("\n", $lines));
    }

    public function failed(Backup $backup): void
    {
        $this->webhooks->failed($backup);

        if (! $this->enabled() || ! (bool) $this->config->get('backkeep.notifications.mail.on_failure', true)) {
            return;
        }

        $lines = [
            'Backkeep could not finish a backup.',
            '',
            'Name: '.$backup->name,
            'Type: '.$backup->type->value,
            'Environment: '.($backup->environment ?? 'unknown'),
            'Error: '.($backup->error ?? 'no error message was recorded'),
        ];

        $this->send('Backkeep: backup '.$backup->name.' failed', implode("\n", $lines));
    }

    /**
     * @param  list<string>  $recipients
     */
    public function test(array $recipients = []): bool
    {
        $to = $recipients === [] ? $this->recipients() : $recipients;

        if ($to === []) {
            return false;
        }

        $this->send(
            'Backkeep: test notification',
            "This is a test notification from Backkeep.\n\nIf you can read it, backup notifications will reach you.",
            $to,
        );

        return true;
    }

    private function enabled(): bool
    {
        return (bool) $this->config->get('backkeep.notifications.mail.enabled', false)
            && $this->recipients() !== [];
    }

    /**
     * @return list<string>
     */
    private function recipients(): array
    {
        $configured = $this->config->get('backkeep.notifications.mail.to', []);
        $recipients = [];

        if (is_string($configured)) {
            $configured = explode(',', $configured);
        }

        if (is_array($configured)) {
            foreach ($configured as $address) {
                if (is_string($address) && trim($address) !== '') {
                    $recipients[] = trim($address);
                }
            }
        }

        return $recipients;
    }

    /**
     * @return list<string>
     */
    private function links(Backup $backup): array
    {
        $links = [];

        if (! (bool) $this->config->get('backkeep.download.enabled', false)) {
            return $links;
        }

        try {
            $links[] = URL::temporarySignedRoute(
                'backkeep.download',
                now()->addMinutes((int) $this->config->get('backkeep.download.ttl', 4320)),
                ['backup' => $backup->getKey()],
            );
        } catch (\Throwable) {
            // No route registered (the application may have disabled it):
            // the mail still goes out, without a link.
        }

        return $links;
    }

    /**
     * @param  list<string>|null  $to
     */
    private function send(string $subject, string $body, ?array $to = null): void
    {
        $recipients = $to ?? $this->recipients();

        if ($recipients === []) {
            return;
        }

        try {
            $this->mailer->raw($body, function ($message) use ($recipients, $subject): void {
                $message->to($recipients)->subject($subject);
            });
        } catch (\Throwable) {
            // Documented above: a failed mail never fails the backup.
        }
    }
}
