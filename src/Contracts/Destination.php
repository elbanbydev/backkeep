<?php

declare(strict_types=1);

namespace Backkeep\Contracts;

use Backkeep\Exceptions\DestinationException;

/**
 * Somewhere a finished backup artifact can live.
 *
 * Implementations must be idempotent about the folder they write into: put()
 * creates whatever directories it needs. A destination that cannot store the
 * file throws DestinationException, and the run records that per destination
 * instead of losing the backup that did succeed.
 */
interface Destination
{
    public function name(): string;

    /**
     * Store the local artifact under $remoteName and return the stored
     * location (a full path, or a disk path, whatever names it best).
     *
     * @throws DestinationException
     */
    public function put(string $localPath, string $remoteName): string;

    public function delete(string $remoteName): bool;

    public function exists(string $remoteName): bool;

    public function size(string $remoteName): ?int;

    /**
     * A human readable location for logs and the backup detail page.
     */
    public function location(string $remoteName): string;

    /**
     * Copy a stored backup down to a local path, so a restore can read it.
     *
     * @throws DestinationException
     */
    public function copyTo(string $remoteName, string $targetPath): void;

    /**
     * A link a human can click, or null when the destination has no web
     * presence (a local folder, an FTP account). Notification mails fall
     * back to the signed download route when this is null.
     */
    public function downloadUrl(string $remoteName): ?string;
}
