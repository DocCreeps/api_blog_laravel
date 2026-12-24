<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Services\TwoFactor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TwoFactorController extends Controller
{
    public function __construct(private TwoFactor $twoFactor) {}

    public function setup(Request $request): JsonResponse
    {
        $request->validate(['password' => ['required', 'current_password:sanctum']]);
        $user = $request->user();
        abort_unless($user->role === UserRole::ADMIN, 403);
        abort_if($user->hasTwoFactor(), 422, 'La double authentification est déjà active.');

        $secret = $this->twoFactor->generateSecret();
        $user->forceFill(['two_factor_secret' => $secret])->save();

        return response()->json([
            'secret' => $secret,
            'otpauth_url' => 'otpauth://totp/'.rawurlencode(config('app.name').':'.$user->email)
                .'?'.http_build_query(['secret' => $secret, 'issuer' => config('app.name')]),
        ]);
    }

    public function confirm(Request $request): JsonResponse
    {
        $request->validate(['code' => ['required', 'string']]);
        $user = $request->user();
        abort_if($user->hasTwoFactor(), 422, 'La double authentification est déjà active.');
        abort_unless($this->twoFactor->verify($user, $request->input('code')), 422, 'Code invalide.');

        $codes = $this->twoFactor->newRecoveryCodes();
        $user->forceFill(['two_factor_confirmed_at' => now(), 'two_factor_recovery_codes' => $codes])->save();
        $user->tokens()->whereKeyNot($user->currentAccessToken()->id)->delete();

        return response()->json(['recovery_codes' => $codes]);
    }

    public function disable(Request $request): JsonResponse
    {
        $request->validate(['password' => ['required', 'current_password:sanctum'], 'code' => ['required', 'string']]);
        $user = $request->user();
        $this->twoFactor->assertValid($user, $request->input('code'));

        $user->forceFill([
            'two_factor_secret' => null, 'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null, 'two_factor_last_step' => null,
        ])->save();

        return response()->json(['message' => 'Double authentification désactivée.']);
    }
}
