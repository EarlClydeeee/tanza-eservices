<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Service extends Model
{
    public const CATEGORIES = [
        'id' => 'Tanza ID',
        'permits' => 'Clearances, permits, and zoning',
        'welfare' => 'Assistance, welfare, and facilities',
        'finance' => 'Finance and taxation',
        'health' => 'Health',
        'school' => 'School and education',
        'people' => "People's corner",
        'civic' => 'Community and civic services',
    ];

    public const FEE_TYPES = ['free' => 'Free', 'fixed' => 'Fixed amount', 'per_copy' => 'Amount per copy', 'assessed' => 'Set by staff on approval'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['requirements' => 'array', 'fields' => 'array', 'online' => 'boolean', 'fee_centavos' => 'integer', 'processing_days' => 'integer'];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class);
    }

    public function scopeSearch(Builder $query, string $text): void
    {
        foreach (preg_split('/\s+/', trim($text), -1, PREG_SPLIT_NO_EMPTY) as $word) {
            $like = '%'.addcslashes($word, '%_\\').'%';
            $query->where(fn ($q) => $q->where('name', 'ilike', $like)->orWhere('description', 'ilike', $like)
                ->orWhereHas('office', fn ($o) => $o->where('name', 'ilike', $like)));
        }
    }

    public function isReport(): bool
    {
        return $this->kind === 'report';
    }

    public function acceptsRequests(): bool
    {
        return $this->online && in_array($this->kind, ['apply', 'report'], true);
    }

    public function acceptsBills(): bool
    {
        return $this->online && $this->kind === 'pay';
    }

    public function feeText(): string
    {
        return match (true) {
            $this->kind === 'pay' => 'Based on your bill',
            $this->fee_type === 'fixed' => Money::peso($this->fee_centavos),
            $this->fee_type === 'per_copy' => Money::peso($this->fee_centavos).' per copy',
            $this->fee_type === 'assessed' => 'Set by the office on approval',
            default => 'Free',
        };
    }

    public function timeText(): string
    {
        return $this->processing_days === 0 ? 'Instant' : $this->processing_days.' working '.($this->processing_days === 1 ? 'day' : 'days');
    }

    /** The parts of a service that must not change under a request that was already sent. */
    public function snapshot(): array
    {
        return $this->only(['name', 'kind', 'fields', 'requirements', 'fee_type', 'fee_centavos', 'processing_days']) + ['office' => $this->office->name];
    }
}
