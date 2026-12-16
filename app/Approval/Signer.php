<?php

declare(strict_types=1);

namespace App\Approval;

use RuntimeException;
use SodiumException;

/**
 * Ed25519 detached signatures over approval hashes (PRD 11.3), with keys from SIGNING_*.
 */
final class Signer
{
    public function sign(string $approvalHash): string
    {
        return base64_encode(sodium_crypto_sign_detached($approvalHash, $this->key('private_key', SODIUM_CRYPTO_SIGN_SECRETKEYBYTES)));
    }

    public function verify(string $approvalHash, string $signature): bool
    {
        $decoded = base64_decode($signature, true);

        if ($decoded === false || strlen($decoded) !== SODIUM_CRYPTO_SIGN_BYTES) {
            return false;
        }

        try {
            return sodium_crypto_sign_verify_detached($decoded, $approvalHash, $this->key('public_key', SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES));
        } catch (SodiumException) {
            return false;
        }
    }

    private function key(string $name, int $length): string
    {
        $key = base64_decode((string) config("siva.signing.{$name}"), true);

        if ($key === false || strlen($key) !== $length) {
            throw new RuntimeException('Kunci penandatangan tidak valid. Jalankan php artisan siva:keygen.');
        }

        return $key;
    }
}
