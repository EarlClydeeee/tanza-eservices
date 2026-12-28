<?php

namespace App\Models;

use App\Enums\RequestStatus;
use App\Enums\Role;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ServiceRequest extends Model
{
    protected $table = 'requests';

    // Status is not fillable. Only RequestWorkflow may change it.
    protected $fillable = ['answers', 'latitude', 'longitude'];

    protected function casts(): array
    {
        return ['status' => RequestStatus::class, 'answers' => 'array', 'snapshot' => 'array', 'due_on' => 'immutable_date', 'closed_at' => 'datetime', 'latitude' => 'float', 'longitude' => 'float'];
    }

    public function getRouteKeyName(): string
    {
        return 'reference';
    }

    /** Requests this person may open. Everyone else gets a 404. */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        match (true) {
            $user->role === Role::Resident => $query->where('requests.user_id', $user->id),
            $user->role === Role::Staff && $user->office_id !== null => $query->where('requests.office_id', $user->office_id),
            default => $query->whereRaw('false'),
        };
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function history(): HasMany
    {
        return $this->hasMany(RequestHistory::class, 'request_id')->orderBy('id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class, 'request_id')->orderBy('created_at');
    }

    public function bills(): HasMany
    {
        return $this->hasMany(Bill::class, 'request_id');
    }

    public function isReport(): bool
    {
        return $this->snapshot['kind'] === 'report';
    }

    public function name(): string
    {
        return $this->snapshot['name'];
    }

    /** Null means staff must enter the amount. */
    public function feeCentavos(): ?int
    {
        $amount = (int) $this->snapshot['fee_centavos'];

        return match ($this->snapshot['fee_type']) {
            'fixed' => $amount,
            'per_copy' => $amount * max(1, (int) ($this->answers['number_of_copies'] ?? 1)),
            'assessed' => null,
            default => 0,
        };
    }

    /** @return array<string, string> Label to answer, in form order. */
    public function labelledAnswers(): array
    {
        $rows = [];
        foreach ($this->snapshot['fields'] as $field) {
            $rows[$field['label']] = (string) ($this->answers[$field['key']] ?? '');
        }

        return $rows;
    }

    public function isLate(): bool
    {
        return in_array($this->status, [RequestStatus::Submitted, RequestStatus::InReview], true) && $this->due_on->isBefore(today());
    }
}
