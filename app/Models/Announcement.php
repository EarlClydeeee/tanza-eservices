<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Announcement extends Model
{
    protected $fillable = ['title', 'topic', 'body', 'published_at', 'user_id'];

    protected function casts(): array
    {
        return ['published_at' => 'datetime'];
    }

    public function scopePublished(Builder $query): void
    {
        $query->where('published_at', '<=', now())->orderByDesc('published_at');
    }
}
