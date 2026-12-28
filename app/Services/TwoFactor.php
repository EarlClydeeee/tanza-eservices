<?php

namespace App\Services;

use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;

class TwoFactor
{
    public function __construct(private Google2FA $engine) {}

    public function ensureSecret(User $user): void
    {
        if (! $user->two_factor_secret) {
            $user->forceFill(['two_factor_secret' => $this->engine->generateSecretKey(32)])->save();
        }
    }

    public function qrSvg(User $user): string
    {
        $url = $this->engine->getQRCodeUrl('Tanza e-Services', $user->email, $user->two_factor_secret);
        $svg = (new Writer(new ImageRenderer(new RendererStyle(200, 1), new SvgImageBackEnd)))->writeString($url);

        return substr($svg, strpos($svg, '<svg'));
    }

    /** Each code works once. */
    public function check(User $user, string $code): bool
    {
        return DB::transaction(function () use ($user, $code) {
            $locked = User::lockForUpdate()->findOrFail($user->id);
            if (! $locked->two_factor_secret) {
                return false;
            }
            $step = $this->engine->verifyKeyNewer($locked->two_factor_secret, $code, (int) $locked->two_factor_last_step);
            if ($step === false) {
                return false;
            }
            $locked->forceFill(['two_factor_last_step' => $step === true ? $this->engine->getTimestamp() : $step, 'two_factor_confirmed_at' => $locked->two_factor_confirmed_at ?? now()])->save();

            return true;
        });
    }
}
