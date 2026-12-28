<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Resident extends Model
{
    protected $fillable = ['first_name', 'last_name', 'birth_date', 'barangay_id', 'street', 'consented_at', 'consent_version', 'notify_email', 'notify_sms'];

    protected function casts(): array
    {
        return ['birth_date' => 'date', 'verified_at' => 'datetime', 'consented_at' => 'datetime', 'notify_email' => 'boolean', 'notify_sms' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function barangay(): BelongsTo
    {
        return $this->belongsTo(Barangay::class);
    }

    public function fullName(): string
    {
        return "{$this->first_name} {$this->last_name}";
    }

    public function address(): string
    {
        return "{$this->street}, {$this->barangay->name}, Tanza, Cavite";
    }
}
