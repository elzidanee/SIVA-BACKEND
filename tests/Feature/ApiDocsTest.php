<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

final class ApiDocsTest extends TestCase
{
    public function test_docs_are_closed_outside_the_local_environment(): void
    {
        $this->get('/docs/api')->assertForbidden();
        $this->get('/docs/api.json')->assertForbidden();
    }

    public function test_docs_describe_the_v1_api_in_the_local_environment(): void
    {
        $this->app['env'] = 'local';

        $this->get('/docs/api')->assertOk();
        $this->getJson('/docs/api.json')
            ->assertOk()
            ->assertJsonPath('info.title', 'SIVA API v1')
            ->assertJsonPath('components.securitySchemes.http.scheme', 'bearer')
            ->assertJsonStructure(['paths' => ['/health', '/auth/login', '/auth/logout', '/me']]);
    }
}
