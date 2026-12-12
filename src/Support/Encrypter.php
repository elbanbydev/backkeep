<?php

declare(strict_types=1);

namespace Backkeep\Support;

use Backkeep\Exceptions\BackkeepException;

/**
 * Optional at-rest encryption for a finished backup file.
 *
 * AES-256-GCM per 1 MiB chunk, each chunk with its own nonce derived from a
 * random 8 byte base plus the chunk index, so a multi-gigabyte archive is
 * never held in memory and a tampered chunk fails authentication instead of
 * decrypting to garbage. The key is any string from your configuration: it is
 * hashed into a 32 byte key here.
 *
 * Format: "BACKKEEP1" | base(8) | repeated [ length(4) | nonce(12) | cipher | tag(16) ]
 */
final class Encrypter
{
    public const MAGIC = 'BACKKEEP1';

    private const CHUNK = 1048576;

    private const TAG_LENGTH = 16;

    private string $key;

    public function __construct(string $key)
    {
        if (trim($key) === '') {
            throw new BackkeepException(
                'Encryption is enabled but backkeep.archive.encryption.key is empty. Set BACKKEEP_ENCRYPTION_KEY.',
            );
        }

        $this->key = hash('sha256', 'backkeep-encryption:'.$key, true);
    }

    /**
     * How many empty reads in a row before a source is called dead. A local
     * file never returns one before its end; a wrapper or a network mount can.
     */
    private const EMPTY_READ_LIMIT = 1000;

    public function isEncrypted(string $path): bool
    {
        if (! is_file($path)) {
            return false;
        }

        $handle = @fopen($path, 'rb');

        if ($handle === false) {
            return false;
        }

        $header = fread($handle, strlen(self::MAGIC));
        fclose($handle);

        return $header === self::MAGIC;
    }

    public function encrypt(string $source, string $target): void
    {
        $in = @fopen($source, 'rb');
        if ($in === false) {
            throw new BackkeepException(sprintf('Could not open [%s] to encrypt it.', $source));
        }

        $out = @fopen($target, 'wb');
        if ($out === false) {
            fclose($in);

            throw new BackkeepException(sprintf('Could not create [%s] for the encrypted backup.', $target));
        }

        $base = random_bytes(8);
        fwrite($out, self::MAGIC.$base);

        $index = 0;
        $stalls = 0;

        try {
            while (! feof($in)) {
                $chunk = fread($in, self::CHUNK);

                if ($chunk === false) {
                    throw new BackkeepException(sprintf('Could not read [%s] while encrypting.', $source));
                }

                if ($chunk === '') {
                    // An empty read before end-of-file is not the end of the
                    // source: a network mount or a wrapper can answer like this
                    // with more data still coming. Stopping here would encrypt a
                    // truncated backup, and nothing after it could tell - the
                    // frames are all valid and the archive simply ends early.
                    if (++$stalls > self::EMPTY_READ_LIMIT) {
                        throw new BackkeepException(sprintf('Reading [%s] stopped before the end of the file; the backup would have been incomplete.', $source));
                    }
                    usleep(1_000);

                    continue;
                }

                $stalls = 0;

                $nonce = $base.pack('N', $index);
                $tag = '';

                $cipher = openssl_encrypt(
                    $chunk,
                    'aes-256-gcm',
                    $this->key,
                    OPENSSL_RAW_DATA,
                    $nonce,
                    $tag,
                    '',
                    self::TAG_LENGTH,
                );

                if ($cipher === false || strlen($tag) !== self::TAG_LENGTH) {
                    throw new BackkeepException('Encryption failed for a chunk of the backup.');
                }

                fwrite($out, pack('N', strlen($cipher)).$nonce.$cipher.$tag);
                $index++;
            }
        } finally {
            fclose($in);
            fclose($out);
        }
    }

    public function decrypt(string $source, string $target): void
    {
        $in = @fopen($source, 'rb');
        if ($in === false) {
            throw new BackkeepException(sprintf('Could not open the encrypted backup [%s].', $source));
        }

        $out = @fopen($target, 'wb');
        if ($out === false) {
            fclose($in);

            throw new BackkeepException(sprintf('Could not create [%s] while decrypting.', $target));
        }

        try {
            $header = $this->readExact($in, strlen(self::MAGIC));

            if ($header !== self::MAGIC) {
                throw new BackkeepException(sprintf('[%s] is not a Backkeep encrypted backup.', $source));
            }

            $base = $this->readExact($in, 8);
            $index = 0;

            while (true) {
                $lengthBytes = fread($in, 4);

                if ($lengthBytes === false || $lengthBytes === '') {
                    break;
                }

                if (strlen($lengthBytes) !== 4) {
                    throw new BackkeepException('The encrypted backup is truncated.');
                }

                $length = unpack('N', $lengthBytes);
                $length = is_array($length) ? (int) $length[1] : 0;

                $nonce = $this->readExact($in, 12);
                $cipher = $length > 0 ? $this->readExact($in, $length) : '';
                $tag = $this->readExact($in, self::TAG_LENGTH);

                if ($nonce !== $base.pack('N', $index)) {
                    throw new BackkeepException('The encrypted backup is out of order or was edited.');
                }

                $plain = openssl_decrypt(
                    $cipher,
                    'aes-256-gcm',
                    $this->key,
                    OPENSSL_RAW_DATA,
                    $nonce,
                    $tag,
                );

                if ($plain === false) {
                    throw new BackkeepException(
                        'This backup could not be decrypted: wrong key, or the file was changed.',
                    );
                }

                fwrite($out, $plain);
                $index++;
            }
        } finally {
            fclose($in);
            fclose($out);
        }
    }

    /**
     * @param  resource  $handle
     */
    private function readExact($handle, int $length): string
    {
        $buffer = '';

        while (strlen($buffer) < $length) {
            $remaining = $length - strlen($buffer);

            if ($remaining < 1) {
                break;
            }

            $read = fread($handle, $remaining);

            if ($read === false || $read === '') {
                throw new BackkeepException('The encrypted backup is truncated.');
            }

            $buffer .= $read;
        }

        return $buffer;
    }
}
