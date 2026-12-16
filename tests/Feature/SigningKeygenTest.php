<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

final class SigningKeygenTest extends TestCase
{
    public function test_show_prints_a_valid_ed25519_key_pair(): void
    {
        $this->assertSame(0, Artisan::call('siva:keygen', ['--show' => true]));
        $output = Artisan::output();

        preg_match('/^SIGNING_PRIVATE_KEY=(\S+)$/m', $output, $private);
        preg_match('/^SIGNING_PUBLIC_KEY=(\S+)$/m', $output, $public);

        $secretKey = base64_decode($private[1], true);
        $publicKey = base64_decode($public[1], true);

        $this->assertSame(SODIUM_CRYPTO_SIGN_SECRETKEYBYTES, strlen((string) $secretKey));
        $this->assertSame(SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES, strlen((string) $publicKey));

        $signature = sodium_crypto_sign_detached('hash', (string) $secretKey);
        $this->assertTrue(sodium_crypto_sign_verify_detached($signature, 'hash', (string) $publicKey));
    }

    public function test_it_writes_keys_to_the_env_file_and_refuses_to_overwrite_without_force(): void
    {
        $directory = sys_get_temp_dir().'/siva-keygen-'.bin2hex(random_bytes(4));
        mkdir($directory);
        file_put_contents($directory.'/.env', "APP_NAME=SIVA\nSIGNING_PRIVATE_KEY=\nSIGNING_PUBLIC_KEY=\n");
        $this->app->useEnvironmentPath($directory);

        try {
            $this->artisan('siva:keygen')->assertSuccessful();
            $first = (string) file_get_contents($directory.'/.env');
            $this->assertMatchesRegularExpression('/^SIGNING_PRIVATE_KEY=\S+$/m', $first);
            $this->assertMatchesRegularExpression('/^SIGNING_PUBLIC_KEY=\S+$/m', $first);

            $this->artisan('siva:keygen')->assertFailed();
            $this->assertSame($first, file_get_contents($directory.'/.env'));

            $this->artisan('siva:keygen', ['--force' => true])->assertSuccessful();
            $this->assertNotSame($first, file_get_contents($directory.'/.env'));
        } finally {
            @unlink($directory.'/.env');
            @rmdir($directory);
        }
    }
}
