<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

test('registers a new user with ulid public id and bearer token', function (): void {
    $response = $this->postJson('/api/v1/auth/register', [
        'name' => 'Aarav Kumar',
        'email' => 'Aarav@Example.com',
        'password' => 'correct-horse-battery',
        'password_confirmation' => 'correct-horse-battery',
        'device_name' => 'web-bff',
    ]);

    $response->assertCreated()
        ->assertJsonStructure([
            'data' => [
                'token',
                'token_type',
                'user' => ['id', 'name', 'email', 'timezone', 'currency'],
            ],
        ])
        ->assertJsonPath('data.token_type', 'Bearer')
        ->assertJsonPath('data.user.email', 'aarav@example.com')
        ->assertJsonPath('data.user.timezone', 'Asia/Kolkata')
        ->assertJsonPath('data.user.currency', 'INR');

    $publicId = $response->json('data.user.id');
    expect($publicId)->toBeString()->and(Str::isUlid($publicId))->toBeTrue();
});

test('rejects duplicate email and passwords shorter than 12 characters', function (): void {
    User::factory()->create(['email' => 'taken@example.com']);

    $this->postJson('/api/v1/auth/register', [
        'name' => 'Duplicate',
        'email' => 'TAKEN@example.com',
        'password' => 'short123',
        'password_confirmation' => 'short123',
    ])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'validation_failed')
        ->assertJsonStructure([
            'error' => [
                'fields' => ['email', 'password'],
            ],
        ]);
});

test('logs in with valid credentials and rejects invalid credentials generically', function (): void {
    $user = User::factory()->create([
        'email' => 'user@example.com',
        'password' => Hash::make('secure-password-123'),
    ]);

    $this->postJson('/api/v1/auth/login', [
        'email' => 'USER@example.com',
        'password' => 'secure-password-123',
        'device_name' => 'pixel-8',
    ])
        ->assertOk()
        ->assertJsonPath('data.user.id', $user->ulid);

    $this->postJson('/api/v1/auth/login', [
        'email' => 'user@example.com',
        'password' => 'wrong-password-123',
    ])
        ->assertUnauthorized()
        ->assertJson([
            'error' => [
                'code' => 'unauthenticated',
                'message' => 'Invalid email or password.',
            ],
        ]);
});

test('requires authentication for me endpoint and updates profile', function (): void {
    $this->getJson('/api/v1/auth/me')
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'unauthenticated');

    $user = User::factory()->create();
    $token = $user->createToken('web-bff')->plainTextToken;

    $this->withToken($token)
        ->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.id', $user->ulid);

    $this->withToken($token)
        ->patchJson('/api/v1/auth/me', [
            'name' => 'Updated Name',
            'timezone' => 'UTC',
            'currency' => 'usd',
        ])
        ->assertOk()
        ->assertJsonPath('data.name', 'Updated Name')
        ->assertJsonPath('data.timezone', 'UTC')
        ->assertJsonPath('data.currency', 'USD');

    $this->withToken($token)
        ->patchJson('/api/v1/auth/me', [
            'timezone' => 'Mars/Olympus',
        ])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'validation_failed');
});

test('logs out current device token and prevents cross-user token revocation', function (): void {
    $userA = User::factory()->create();
    $tokenA1 = $userA->createToken('laptop');
    $tokenA2 = $userA->createToken('phone');

    $userB = User::factory()->create();
    $tokenB = $userB->createToken('user-b-device');

    // User B cannot revoke User A's token.
    $this->withToken($tokenB->plainTextToken)
        ->deleteJson('/api/v1/auth/tokens/'.$tokenA2->accessToken->id)
        ->assertNotFound()
        ->assertJsonPath('error.code', 'not_found');

    $this->app['auth']->forgetGuards();

    // User A lists their tokens.
    $this->withToken($tokenA1->plainTextToken)
        ->getJson('/api/v1/auth/tokens')
        ->assertOk()
        ->assertJsonCount(2, 'data');

    // User A logs out current device only.
    $this->withToken($tokenA1->plainTextToken)
        ->postJson('/api/v1/auth/logout')
        ->assertOk();

    expect($userA->tokens()->count())->toBe(1)
        ->and($userA->tokens()->first()?->id)->toBe($tokenA2->accessToken->id);
});

test('reset password changes password and revokes all existing tokens', function (): void {
    $user = User::factory()->create([
        'email' => 'reset@example.com',
        'password' => Hash::make('old-password-12345'),
    ]);

    $user->createToken('laptop');
    $user->createToken('phone');

    $resetToken = Password::createToken($user);

    $this->postJson('/api/v1/auth/reset-password', [
        'token' => $resetToken,
        'email' => 'reset@example.com',
        'password' => 'new-password-12345',
        'password_confirmation' => 'new-password-12345',
    ])
        ->assertOk();

    expect($user->fresh()?->tokens()->count())->toBe(0)
        ->and(Hash::check('new-password-12345', (string) $user->fresh()?->password))->toBeTrue();
});
