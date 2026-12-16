<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $keyPair = sodium_crypto_sign_keypair();

        config([
            'siva.signing.private_key' => base64_encode(sodium_crypto_sign_secretkey($keyPair)),
            'siva.signing.public_key' => base64_encode(sodium_crypto_sign_publickey($keyPair)),
        ]);
    }
}
