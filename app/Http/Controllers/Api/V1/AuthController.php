<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Money\Actions\SeedUserDefaults;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auth\ForgotPasswordRequest;
use App\Http\Requests\Api\V1\Auth\LoginRequest;
use App\Http\Requests\Api\V1\Auth\RegisterRequest;
use App\Http\Requests\Api\V1\Auth\ResetPasswordRequest;
use App\Http\Requests\Api\V1\Auth\UpdateProfileRequest;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

final class AuthController extends Controller
{
    public function register(RegisterRequest $request, SeedUserDefaults $seedUserDefaults): JsonResponse
    {
        $validated = $request->validated();

        $user = DB::transaction(function () use ($validated, $seedUserDefaults): User {
            $user = User::query()->create([
                'name' => $validated['name'],
                'email' => Str::lower($validated['email']),
                'password' => $validated['password'],
                'timezone' => $validated['timezone'] ?? config('lifeos.default_timezone'),
                'currency' => Str::upper($validated['currency'] ?? config('lifeos.default_currency')),
            ]);

            $seedUserDefaults->handle($user);

            return $user;
        });

        $token = $user->createToken($validated['device_name'] ?? 'api')->plainTextToken;

        return response()->json([
            'data' => [
                'token' => $token,
                'token_type' => 'Bearer',
                'user' => UserResource::make($user)->resolve($request),
            ],
        ], 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $email = Str::lower($validated['email']);

        $user = User::query()->where('email', $email)->first();

        if (! $user instanceof User || ! Hash::check($validated['password'], $user->password)) {
            return response()->json([
                'error' => [
                    'code' => 'unauthenticated',
                    'message' => 'Invalid email or password.',
                ],
            ], 401);
        }

        $token = $user->createToken($validated['device_name'] ?? 'api')->plainTextToken;

        return response()->json([
            'data' => [
                'token' => $token,
                'token_type' => 'Bearer',
                'user' => UserResource::make($user)->resolve($request),
            ],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $token = $request->user()?->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        return response()->json([
            'data' => [
                'message' => 'Logged out successfully.',
            ],
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'data' => UserResource::make($request->user())->resolve($request),
        ]);
    }

    public function updateProfile(UpdateProfileRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        if (isset($validated['currency'])) {
            $validated['currency'] = Str::upper($validated['currency']);
        }

        $user->fill($validated)->save();

        return response()->json([
            'data' => UserResource::make($user)->resolve($request),
        ]);
    }

    public function tokens(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $currentToken = $user->currentAccessToken();
        $currentTokenId = $currentToken->id;

        $tokens = $user->tokens()
            ->latest('id')
            ->get()
            ->map(fn (PersonalAccessToken $token): array => [
                'id' => $token->id,
                'name' => $token->name,
                'last_used_at' => $token->last_used_at?->utc()->toIso8601ZuluString(),
                'expires_at' => $token->expires_at?->utc()->toIso8601ZuluString(),
                'created_at' => $token->created_at?->utc()->toIso8601ZuluString(),
                'is_current' => $token->id === $currentTokenId,
            ]);

        return response()->json([
            'data' => $tokens,
        ]);
    }

    public function revokeToken(Request $request, int $tokenId): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $deleted = $user->tokens()->whereKey($tokenId)->delete();

        if ($deleted === 0) {
            return response()->json([
                'error' => [
                    'code' => 'not_found',
                    'message' => 'Token not found.',
                ],
            ], 404);
        }

        return response()->json([
            'data' => [
                'message' => 'Token revoked successfully.',
            ],
        ]);
    }

    public function forgotPassword(ForgotPasswordRequest $request): JsonResponse
    {
        Password::sendResetLink(['email' => Str::lower($request->validated('email'))]);

        return response()->json([
            'data' => [
                'message' => 'If an account exists for that email, a password reset link has been sent.',
            ],
        ]);
    }

    public function resetPassword(ResetPasswordRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $status = Password::reset(
            [
                'email' => Str::lower($validated['email']),
                'password' => $validated['password'],
                'password_confirmation' => $validated['password'],
                'token' => $validated['token'],
            ],
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                ])->save();

                $user->tokens()->delete();
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            return response()->json([
                'error' => [
                    'code' => 'validation_failed',
                    'message' => 'The password reset token is invalid or has expired.',
                    'fields' => [
                        'token' => ['The password reset token is invalid or has expired.'],
                    ],
                ],
            ], 422);
        }

        return response()->json([
            'data' => [
                'message' => 'Password has been reset successfully.',
            ],
        ]);
    }
}
