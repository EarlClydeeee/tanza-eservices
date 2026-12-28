<?php

namespace App\Enums;

enum Role: string
{
    case Resident = 'resident';
    case Staff = 'staff';
    case Treasury = 'treasury';
    case Admin = 'admin';

    public function label(): string
    {
        return match ($this) {
            self::Resident => 'Resident',
            self::Staff => 'Office staff',
            self::Treasury => 'Treasury staff',
            self::Admin => 'Administrator',
        };
    }
}
