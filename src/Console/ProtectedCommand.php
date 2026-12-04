<?php

declare(strict_types=1);

namespace Hifz\Console;

use Hifz\Support\ProtectedCopy;
use Illuminate\Console\Command;

/**
 * The copies taken before a restore: what is there, and deleting one.
 *
 * Nothing here happens automatically. A protected copy is kept until someone
 * names it and asks for it to go, because the moment it is gone the state
 * before the last restore is gone with it.
 */
final class ProtectedCommand extends Command
{
    protected $signature = 'hifz:protected
        {action=list : list or delete}
        {name? : The protected copy to delete, as listed}';

    protected $description = 'List or delete the protected copies taken before restores.';

    private function stringArgument(string $name): string
    {
        $value = $this->argument($name);

        return is_string($value) ? $value : '';
    }

    public function handle(ProtectedCopy $protected): int
    {
        $action = $this->stringArgument('action');

        if ($action === 'list') {
            return $this->list($protected);
        }

        if ($action === 'delete') {
            return $this->delete($protected, $this->stringArgument('name'));
        }

        $this->error('Use: hifz:protected list, or hifz:protected delete <name>.');

        return self::FAILURE;
    }

    private function list(ProtectedCopy $protected): int
    {
        $copies = $protected->all();

        $this->line('Protected copies in '.$protected->directory());

        if ($copies === []) {
            $this->line('None.');

            return self::SUCCESS;
        }

        $this->table(
            ['Name', 'Taken', 'Size', 'Files', 'Reason'],
            array_map(static fn (array $copy): array => [
                $copy['name'],
                $copy['created_at'],
                number_format($copy['size'] / 1024, 1).' KB',
                (string) $copy['files'],
                $copy['reason'],
            ], $copies),
        );

        return self::SUCCESS;
    }

    private function delete(ProtectedCopy $protected, string $name): int
    {
        if (trim($name) === '') {
            $this->error('Name the copy to delete: hifz:protected delete hifz-protected_2026-12-04_14-00-00');

            return self::FAILURE;
        }

        if ($protected->find($name) === null) {
            $this->error(sprintf('There is no protected copy called [%s].', $name));

            return self::FAILURE;
        }

        if (! $protected->delete($name)) {
            $this->error(sprintf('Could not delete [%s]. Check the permissions on %s.', $name, $protected->directory()));

            return self::FAILURE;
        }

        $this->info(sprintf('Deleted %s. The state it held can no longer be restored.', $name));

        return self::SUCCESS;
    }
}
