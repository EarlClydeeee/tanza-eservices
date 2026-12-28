<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class StaffAccounts
{
    public function invite(string $name, string $email, Role $role, ?int $officeId): User
    {
        $user = User::create(['name' => $name, 'email' => $email, 'role' => $role, 'office_id' => $role === Role::Staff ? $officeId : null, 'password' => Str::random(40)]);
        AuditLog::record('staff.created', 'user:'.$user->id, ['role' => $role->value, 'office_id' => $user->office_id]);
        Password::sendResetLink(['email' => $email]);

        return $user;
    }

    public function reset(User $user): void
    {
        $user->forceFill(['password' => Str::random(40), 'two_factor_secret' => null, 'two_factor_confirmed_at' => null, 'two_factor_last_step' => null])->save();
        DB::table('sessions')->where('user_id', $user->id)->delete();
        AuditLog::record('staff.access_reset', 'user:'.$user->id);
        Password::sendResetLink(['email' => $user->email]);
    }
}
