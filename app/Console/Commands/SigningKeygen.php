<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Generates the Ed25519 key pair used to sign approvals (PRD 11.3), base64 encoded.
 */
#[Signature('siva:keygen {--show : Tampilkan kunci tanpa menulis ke .env} {--force : Timpa kunci yang sudah ada}')]
#[Description('Buat pasangan kunci penandatangan persetujuan (Ed25519) dan simpan ke .env')]
final class SigningKeygen extends Command
{
    public function handle(): int
    {
        $keyPair = sodium_crypto_sign_keypair();
        $privateKey = base64_encode(sodium_crypto_sign_secretkey($keyPair));
        $publicKey = base64_encode(sodium_crypto_sign_publickey($keyPair));

        if ($this->option('show')) {
            $this->line("SIGNING_PRIVATE_KEY={$privateKey}");
            $this->line("SIGNING_PUBLIC_KEY={$publicKey}");

            return self::SUCCESS;
        }

        $envPath = $this->laravel->environmentFilePath();

        if (! is_file($envPath)) {
            $this->components->error("File .env tidak ditemukan di {$envPath}.");

            return self::FAILURE;
        }

        $contents = (string) file_get_contents($envPath);
        $hasExistingKey = preg_match('/^SIGNING_PRIVATE_KEY=\S+/m', $contents) === 1;

        if ($hasExistingKey && ! $this->option('force')) {
            $this->components->error('Kunci penandatangan sudah ada. Pakai --force untuk menimpa (persetujuan lama tidak bisa diverifikasi lagi).');

            return self::FAILURE;
        }

        $contents = $this->setEnvValue($contents, 'SIGNING_PRIVATE_KEY', $privateKey);
        $contents = $this->setEnvValue($contents, 'SIGNING_PUBLIC_KEY', $publicKey);
        file_put_contents($envPath, $contents);

        $this->components->info('Kunci penandatangan disimpan ke .env.');

        return self::SUCCESS;
    }

    private function setEnvValue(string $contents, string $key, string $value): string
    {
        $line = "{$key}={$value}";
        $pattern = '/^'.preg_quote($key, '/').'=.*$/m';

        if (preg_match($pattern, $contents) === 1) {
            return (string) preg_replace($pattern, $line, $contents);
        }

        return rtrim($contents, "\r\n").PHP_EOL.$line.PHP_EOL;
    }
}
