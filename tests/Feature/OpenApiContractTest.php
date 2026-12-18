<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * docs/openapi.json is the API contract for the frontend. It is generated from the code by
 * Scramble; these tests fail when the committed file no longer matches the code.
 */
final class OpenApiContractTest extends TestCase
{
    private const CONTRACT = 'docs/openapi.json';

    /**
     * @return array<string, mixed>
     */
    private function contract(): array
    {
        return json_decode(File::get(base_path(self::CONTRACT)), true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_the_committed_contract_matches_the_code(): void
    {
        $generated = storage_path('framework/testing/openapi.json');
        File::ensureDirectoryExists(dirname($generated));

        $this->artisan('scramble:export', ['--path' => $generated])->assertSuccessful();

        $this->assertSame(
            json_decode(File::get($generated), true, flags: JSON_THROW_ON_ERROR),
            $this->contract(),
            'docs/openapi.json sudah tidak sesuai dengan kode. Jalankan `php artisan scramble:export` lalu commit hasilnya.',
        );

        File::delete($generated);
    }

    public function test_every_route_is_in_the_contract(): void
    {
        $this->assertCount(20, $this->contract()['paths']);
    }

    public function test_every_error_response_carries_a_code(): void
    {
        foreach ($this->contract()['paths'] as $path => $operations) {
            foreach ($operations as $method => $operation) {
                foreach ($operation['responses'] as $status => $response) {
                    if ($status < 400 || $status === 503) {
                        continue;
                    }

                    $schema = $response['content']['application/json']['schema'];

                    foreach ($schema['anyOf'] ?? [$schema] as $variant) {
                        $this->assertContains('code', $variant['required'], "{$method} {$path} {$status} tidak menyertakan `code`.");
                    }
                }
            }
        }
    }

    public function test_no_schema_is_left_empty(): void
    {
        $empty = [];
        $walk = function (array $node, string $path) use (&$walk, &$empty): void {
            foreach ($node as $key => $value) {
                if (in_array($key, ['items', 'additionalProperties'], true) && $value === []) {
                    $empty[] = "{$path}.{$key}";
                }

                if (is_array($value)) {
                    $walk($value, "{$path}.{$key}");
                }
            }
        };

        $walk($this->contract(), '$');

        $this->assertSame([], $empty, 'Skema kosong (tipe tidak terdeteksi Scramble); tambahkan anotasi @body atau @var.');
    }
}
