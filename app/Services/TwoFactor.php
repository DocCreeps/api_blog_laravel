<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** TOTP (RFC 6238) : SHA-1, 6 chiffres, 30 secondes. */
class TwoFactor
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public function generateSecret(): string
    {
        return implode('', array_map(fn () => self::ALPHABET[random_int(0, 31)], range(1, 32)));
    }

    public function codeAt(string $secret, int $step): string
    {
        $bits = '';
        foreach (str_split($secret) as $char) {
            $bits .= str_pad(decbin(strpos(self::ALPHABET, $char)), 5, '0', STR_PAD_LEFT);
        }
        $key = implode('', array_map(fn ($b) => chr(bindec($b)), str_split(substr($bits, 0, intdiv(strlen($bits), 8) * 8), 8)));

        $hash = hash_hmac('sha1', pack('J', $step), $key, true);
        $offset = ord($hash[19]) & 0x0F;
        $value = unpack('N', substr($hash, $offset, 4))[1] & 0x7FFFFFFF;

        return str_pad((string) ($value % 1000000), 6, '0', STR_PAD_LEFT);
    }

    /** Accepte un pas d'écart, et refuse la réutilisation d'un code. */
    public function verify(User $user, ?string $code): bool
    {
        if (! $code || ! $user->two_factor_secret) {
            return false;
        }

        $now = intdiv(now()->getTimestamp(), 30);

        foreach ([$now - 1, $now, $now + 1] as $step) {
            if ($step > (int) $user->two_factor_last_step
                && hash_equals($this->codeAt($user->two_factor_secret, $step), $code)) {
                $user->forceFill(['two_factor_last_step' => $step])->save();

                return true;
            }
        }

        return false;
    }

    public function useRecoveryCode(User $user, ?string $code): bool
    {
        $codes = $user->two_factor_recovery_codes ?? [];

        if (! $code || ! in_array($code, $codes, true)) {
            return false;
        }

        $user->forceFill(['two_factor_recovery_codes' => array_values(array_diff($codes, [$code]))])->save();

        return true;
    }

    public function newRecoveryCodes(): array
    {
        return array_map(fn () => Str::random(10), range(1, 8));
    }

    public function assertValid(User $user, ?string $code): void
    {
        if (! $this->verify($user, $code) && ! $this->useRecoveryCode($user, $code)) {
            throw ValidationException::withMessages(['code' => ['Code de vérification requis ou invalide.']]);
        }
    }
}
