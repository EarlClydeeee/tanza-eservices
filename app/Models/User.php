<?php

namespace App\Models;

use App\Enums\Role;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $fillable = ['name', 'email', 'mobile', 'password', 'role', 'office_id', 'is_active'];

    protected $hidden = ['password', 'remember_token', 'two_factor_secret'];

    protected $attributes = ['role' => 'resident', 'is_active' => true];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'mobile_verified_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'two_factor_secret' => 'encrypted',
            'password' => 'hashed',
            'role' => Role::class,
            'is_active' => 'boolean',
        ];
    }

    public function resident(): HasOne
    {
        return $this->hasOne(Resident::class);
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class);
    }

    public function requests(): HasMany
    {
        return $this->hasMany(ServiceRequest::class);
    }

    public function notices(): HasMany
    {
        return $this->hasMany(Notice::class);
    }

    public function isResident(): bool
    {
        return $this->role === Role::Resident;
    }

    public function hasVerifiedContact(): bool
    {
        return $this->email_verified_at !== null || $this->mobile_verified_at !== null;
    }

    public function canVerifyResidents(): bool
    {
        return $this->role === Role::Admin
            || ($this->role === Role::Staff && $this->office?->name === config('tanza.verifying_office'));
    }

    public function homePath(): string
    {
        return match ($this->role) {
            Role::Resident => '/my',
            Role::Staff => '/staff',
            Role::Treasury => '/treasury',
            Role::Admin => '/admin',
        };
    }
}
