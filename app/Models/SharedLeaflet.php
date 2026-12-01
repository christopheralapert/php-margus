<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class SharedLeaflet extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['token_hash', 'locale', 'content', 'expires_at'];

    protected $hidden = ['token_hash', 'content'];

    protected function casts(): array
    {
        return [
            'content' => 'encrypted:array',
            'expires_at' => 'immutable_datetime',
        ];
    }

    public function scopeAvailable(Builder $query, string $locale, string $token): Builder
    {
        return $query->where('locale', $locale)
            ->where('token_hash', hash('sha256', $token))
            ->where('expires_at', '>', now());
    }
}
