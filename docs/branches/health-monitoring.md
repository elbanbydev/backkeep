# Branch: health monitoring

**What it adds.** `backkeep:doctor`, which answers the question a backup system
never answers by itself: *is it still running?* Plus webhook notifications for
Slack, Discord and Telegram.

## Why this is the important one

Almost every "we lost the data" story has the same shape: the backups stopped
weeks ago and nobody noticed, because a backup that is not running produces no
errors. It is silent. Mail on failure only helps if someone reads mail.

## `backkeep:doctor`

```bash
php artisan backkeep:doctor
php artisan backkeep:doctor --json
```

| Check | Fails when |
| --- | --- |
| Last successful backup | older than `monitoring.stale_after_hours` (default 48), or never |
| Failures in the last 24 hours | any |
| Destinations | none enabled, or one cannot be built |
| Free space where the archive is built | under `monitoring.minimum_free_megabytes` |
| Schedule | off and no manual backup has ever run |

`--json` prints the same report as an object, which is what an uptime monitor
wants: point it at a small route that returns `HealthChecker::check()->toArray()`
and alert on `ok: false`.

## Webhooks

```php
'monitoring' => [
    'webhooks' => [
        ['driver' => 'slack', 'url' => env('BACKKEEP_SLACK_WEBHOOK')],
        ['driver' => 'telegram', 'url' => 'https://api.telegram.org/bot.../sendMessage', 'chat_id' => '123'],
    ],
],
```

Every success and failure posts a line. A failing webhook never fails a
backup: the send is wrapped and ignored.

## What it does not do

- It does not verify the contents of the stored files. That is the
  integrity-verification branch.
- It does not page anyone on its own. It gives you a report and a webhook; the
  alerting rule is yours.
