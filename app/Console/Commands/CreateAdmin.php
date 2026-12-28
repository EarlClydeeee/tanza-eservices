<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\User;
use App\Services\StaffAccounts;
use Illuminate\Console\Command;

class CreateAdmin extends Command
{
    protected $signature = 'tanza:admin {email} {name}';

    protected $description = 'Create an administrator and email a link to set the password';

    public function handle(StaffAccounts $accounts): int
    {
        $email = strtolower($this->argument('email'));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || User::where('email', $email)->exists()) {
            $this->error('Use a valid email that has no account yet.');

            return self::FAILURE;
        }
        $accounts->invite($this->argument('name'), $email, Role::Admin, null);
        $this->info('Administrator created. Check the email for the link.');

        return self::SUCCESS;
    }
}
