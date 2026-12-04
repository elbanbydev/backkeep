<?php

declare(strict_types=1);

use Backkeep\Exceptions\BackkeepException;
use Backkeep\Support\Encrypter;

it('round trips a file', function (): void {
    $source = tempnam(sys_get_temp_dir(), 'backkeep-plain-');
    $encrypted = tempnam(sys_get_temp_dir(), 'backkeep-enc-');
    $decrypted = tempnam(sys_get_temp_dir(), 'backkeep-dec-');

    file_put_contents((string) $source, str_repeat('backup data ', 5000));

    $encrypter = new Encrypter('a long secret key');
    $encrypter->encrypt((string) $source, (string) $encrypted);

    expect($encrypter->isEncrypted((string) $encrypted))->toBeTrue()
        ->and(file_get_contents((string) $encrypted))->not->toBe(file_get_contents((string) $source));

    $encrypter->decrypt((string) $encrypted, (string) $decrypted);

    expect(file_get_contents((string) $decrypted))->toBe(file_get_contents((string) $source));

    @unlink((string) $source);
    @unlink((string) $encrypted);
    @unlink((string) $decrypted);
});

it('refuses a file that was edited', function (): void {
    $source = tempnam(sys_get_temp_dir(), 'backkeep-plain-');
    $encrypted = tempnam(sys_get_temp_dir(), 'backkeep-enc-');
    $decrypted = tempnam(sys_get_temp_dir(), 'backkeep-dec-');

    file_put_contents((string) $source, 'the real backup');

    $encrypter = new Encrypter('a long secret key');
    $encrypter->encrypt((string) $source, (string) $encrypted);

    $bytes = (string) file_get_contents((string) $encrypted);
    $bytes[strlen($bytes) - 20] = 'X';
    file_put_contents((string) $encrypted, $bytes);

    expect(fn () => $encrypter->decrypt((string) $encrypted, (string) $decrypted))
        ->toThrow(BackkeepException::class);

    @unlink((string) $source);
    @unlink((string) $encrypted);
    @unlink((string) $decrypted);
});

it('refuses an empty key', function (): void {
    expect(fn () => new Encrypter(' '))->toThrow(BackkeepException::class);
});
