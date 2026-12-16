<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Enums\Lane;
use App\Support\CanonicalJson;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class CanonicalJsonTest extends TestCase
{
    public function test_object_keys_are_sorted_recursively_and_list_order_is_kept(): void
    {
        $encoded = CanonicalJson::encode([
            'b' => ['z' => 1, 'a' => [3, 1, 2]],
            'a' => 'x',
        ]);

        $this->assertSame('{"a":"x","b":{"a":[3,1,2],"z":1}}', $encoded);
    }

    public function test_same_data_in_any_key_order_hashes_the_same(): void
    {
        $this->assertSame(
            CanonicalJson::hash(['claim_id' => 1, 'amount' => '10.00']),
            CanonicalJson::hash(['amount' => '10.00', 'claim_id' => 1]),
        );
    }

    public function test_unicode_and_slashes_are_not_escaped_and_enums_use_their_value(): void
    {
        $this->assertSame('{"lane":"B","text":"Rawat inap/ruang é"}', CanonicalJson::encode(['text' => 'Rawat inap/ruang é', 'lane' => Lane::B]));
    }

    public function test_floats_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        CanonicalJson::encode(['amount' => 10.5]);
    }
}
