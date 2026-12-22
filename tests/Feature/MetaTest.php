<?php

declare(strict_types=1);

test('returns api v1 meta payload', function (): void {
    $this->getJson('/api/v1/meta')
        ->assertOk()
        ->assertJsonStructure([
            'data' => [
                'min_supported_app_version',
                'latest_app_version',
                'server_time',
            ],
        ]);
});

test('returns standard error envelope for unknown api routes', function (): void {
    $this->getJson('/api/v1/does-not-exist')
        ->assertNotFound()
        ->assertJson([
            'error' => [
                'code' => 'not_found',
            ],
        ]);
});
