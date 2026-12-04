<?php

declare(strict_types=1);

namespace Hifz\Console;

use Hifz\Notifications\Notifier;
use Hifz\Notifications\WebhookNotifier;
use Illuminate\Console\Command;

final class NotifyTestCommand extends Command
{
    protected $signature = 'hifz:notify-test
        {--to=* : Send to these addresses instead of the configured ones}';

    protected $description = 'Send a test notification so you know the mail settings work.';

    public function handle(Notifier $notifier, WebhookNotifier $webhooks): int
    {
        $to = $this->option('to');
        $recipients = [];

        if (is_array($to)) {
            foreach ($to as $address) {
                if (is_string($address) && trim($address) !== '') {
                    $recipients[] = trim($address);
                }
            }
        }

        $failed = false;
        $mailSent = $notifier->test($recipients);
        $results = $webhooks->send('Hifz: test notification. If you can read this, backup alerts will reach you.');

        if ($mailSent) {
            $this->info('Test mail sent.');
        }

        foreach ($results as $result) {
            $this->line(sprintf('Webhook %s: %s (%s)', $result['driver'], $result['ok'] ? 'delivered' : 'FAILED', $result['detail']));
            $failed = $failed || ! $result['ok'];
        }

        if (! $mailSent && $results === []) {
            $this->error('Nothing to test: configure hifz.notifications.mail.to (or pass --to), or a webhook under hifz.monitoring.webhooks.');

            return self::FAILURE;
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
