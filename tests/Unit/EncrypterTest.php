<?php

declare(strict_types=1);

use Backkeep\Exceptions\BackkeepException;
use Backkeep\Support\Encrypter;

/**
 * Hands back the first part of the source, then an empty read, then the rest -
 * what a wrapper or a network mount does while more data is still coming.
 */
final class StallingReadWrapper
{
    public static string $head = '';

    public static string $tail = '';

    public static int $step = 0;

    public static bool $registered = false;

    /** @var resource|null */
    public $context;

    public function stream_open(string $path, string $mode, int $options, ?string &$opened): bool
    {
        $opened = $path;
        self::$step = 0;

        return true;
    }

    public function stream_read(int $count): string
    {
        $step = self::$step++;

        return match (true) {
            $step === 0 => self::$head,
            $step === 1 => '',
            default => self::$tail,
        };
    }

    public function stream_eof(): bool
    {
        return self::$step > 2;
    }

    public function stream_stat(): array
    {
        return [];
    }
}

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

it('does not treat an empty read as the end of the source', function () {
    $key = str_repeat('k', 32);
    $encrypter = new Encrypter($key);

    $plain = str_repeat('backup-bytes-', 500);
    $source = tempnam(sys_get_temp_dir(), 'bk-src');
    $target = tempnam(sys_get_temp_dir(), 'bk-enc');
    $restored = tempnam(sys_get_temp_dir(), 'bk-out');

    if (! StallingReadWrapper::$registered) {
        stream_wrapper_register('bkstall', StallingReadWrapper::class);
        StallingReadWrapper::$registered = true;
    }

    StallingReadWrapper::$head = substr($plain, 0, 1000);
    StallingReadWrapper::$tail = substr($plain, 1000);

    $encrypter->encrypt('bkstall://source', $target);
    $encrypter->decrypt($target, $restored);

    expect(file_get_contents($restored))->toBe($plain);

    @unlink($source);
    @unlink($target);
    @unlink($restored);
});
