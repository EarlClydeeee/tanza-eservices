<?php

namespace App\Services;

use App\Contracts\SmsSender;
use App\Models\User;
use App\Models\VerificationCode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

class ContactVerifier
{
    public const MAX_ATTEMPTS = 5;

    public function __construct(private SmsSender $sms) {}

    public function send(User $user, string $channel): void
    {
        $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);
        VerificationCode::updateOrCreate(['user_id' => $user->id], [
            'channel' => $channel, 'code_hash' => Hash::make($code), 'attempts' => 0, 'expires_at' => now()->addMinutes(10),
        ]);
        $text = "Your Tanza e-Services code is $code. It expires in 10 minutes. Do not share it.";
        $channel === 'sms'
            ? $this->sms->send($user->mobile, $text)
            : Mail::raw($text, fn ($m) => $m->to($user->email)->subject('Your verification code'));
    }

    public function check(User $user, string $code): bool
    {
        return DB::transaction(function () use ($user, $code) {
            $row = VerificationCode::where('user_id', $user->id)->lockForUpdate()->first();
            if (! $row || $row->expires_at->isPast() || $row->attempts >= self::MAX_ATTEMPTS) {
                return false;
            }
            if (! Hash::check($code, $row->code_hash)) {
                $row->increment('attempts');

                return false;
            }
            $user->forceFill([$row->channel === 'sms' ? 'mobile_verified_at' : 'email_verified_at' => now()])->save();
            $row->delete();

            return true;
        });
    }
}
