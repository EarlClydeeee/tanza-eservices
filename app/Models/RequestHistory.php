<?php

namespace App\Models;

use App\Enums\RequestStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RequestHistory extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'request_history';

    protected $fillable = ['status', 'note', 'user_id'];

    protected function casts(): array
    {
        return ['status' => RequestStatus::class];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
