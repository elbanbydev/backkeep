<?php

declare(strict_types=1);

namespace Hifz\Console;

use Hifz\Notifications\Notifier;
use Illuminate\Console\Command;

final class NotifyTestCommand extends Command
{
    protected $signature = 'hifz:notify-test
        {--to=* : Send to these addresses instead of the configured ones}';

    protected $description = 'Send a test notification so you know the mail settings work.';

    public function handle(Notifier $notifier): int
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

        if (! $notifier->test($recipients)) {
            $this->error('No recipients: configure hifz.notifications.mail.to or pass --to.');

            return self::FAILURE;
        }

        $this->info('Test notification sent.');

        return self::SUCCESS;
    }
}
