# Contributing

Thanks for looking. A few things keep this package easy to trust:

1. **Every change comes with a test.** `vendor/bin/pest`.
2. **Run the checks before pushing:** `composer check` runs Pint, PHPStan
   (level 8) and the suite.
3. **Say what is not tested.** If a driver or a destination was only exercised
   against fixtures, write that in the docs. This package prefers an honest
   limit over a confident guess.
4. **Keep the surface small.** One more option is one more thing to get wrong
   in the middle of a disaster recovery.

## Adding a destination

Implement `Backkeep\Contracts\Destination`, add it to
`Backkeep\Destinations\DestinationResolver`, cover it with a test, and document
what happens when it is unreachable: a destination that fails must never take
the backup down with it while another one accepted the file.

## Adding a database driver

Implement `Backkeep\Contracts\DatabaseDumper`. A dumper that cannot produce a dump
it can also restore is worse than no dumper, so the restore path is part of
the same change.
