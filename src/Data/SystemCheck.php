<?php

declare(strict_types=1);

namespace Hifz\Data;

/**
 * The result of the self-test: what the server can and cannot do.
 */
final class SystemCheck
{
    /**
     * @param list<array{label:string, ok:bool, detail:string}> $items
     */
    public function __construct(public readonly array $items)
    {
    }

    public function ok(): bool
    {
        foreach ($this->items as $item) {
            if ($item['ok'] === false) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return list<array{label:string, ok:bool, detail:string}>
     */
    public function failures(): array
    {
        return array_values(array_filter(
            $this->items,
            static fn (array $item): bool => $item['ok'] === false,
        ));
    }
}
