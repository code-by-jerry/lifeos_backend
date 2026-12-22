<?php

declare(strict_types=1);

test('readiness health endpoint reports database ok', function (): void {
    $this->getJson('/api/v1/health/ready')
        ->assertOk()
        ->assertJsonPath('data.status', 'ready')
        ->assertJsonPath('data.database', 'ok');
});

test('liveness up endpoint responds ok', function (): void {
    $this->get('/up')->assertOk();
});
