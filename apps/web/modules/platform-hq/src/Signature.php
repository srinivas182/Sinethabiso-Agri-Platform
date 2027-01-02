<?php

namespace Modules\PlatformHq;

use SodiumException;

/** Ed25519, the same as "openssl pkeyutl" on the server of a customer. The secret half never comes to this server. */
class Signature
{
    /** Every public key of this kind begins like this. */
    private const START = '302a300506032b6570032100';

    /** @return string|null The 32 bytes inside a public key */
    public static function key(string $pem): ?string
    {
        if (! preg_match('/^-----BEGIN PUBLIC KEY-----\s+([A-Za-z0-9+\/=\s]+)-----END PUBLIC KEY-----\s*$/', trim($pem), $part)) {
            return null;
        }
        $bytes = base64_decode((string) preg_replace('/\s/', '', $part[1]), true);

        return $bytes !== false && strlen($bytes) === 44 && str_starts_with(bin2hex($bytes), self::START) ? substr($bytes, 12) : null;
    }

    public static function fits(string $signature, string $text, string $pem): bool
    {
        $key = self::key($pem);
        if ($key === null || $key === '' || strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES) {
            return false;
        }
        try {
            return sodium_crypto_sign_verify_detached($signature, $text, $key);
        } catch (SodiumException) {
            return false;
        }
    }
}
