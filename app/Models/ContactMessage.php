<?php

namespace App\Models;

use App\Support\Like;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class ContactMessage extends Model
{
    protected $fillable = ['name', 'email', 'message', 'read_at'];

    protected $casts = [
        'read_at' => 'datetime',
    ];

    /**
     * @param  string|null  $state  'unread' or 'read'; anything else = all
     */
    public function scopeWithReadState(Builder $query, ?string $state): Builder
    {
        return match ($state) {
            'unread' => $query->whereNull('read_at'),
            'read' => $query->whereNotNull('read_at'),
            default => $query,
        };
    }

    public function scopeSearch(Builder $query, string $term): Builder
    {
        $term = trim($term);
        if ($term === '') {
            return $query;
        }

        $like = Like::contains($term);

        return $query->where(function (Builder $q) use ($like) {
            $q->whereRaw("name like ? escape '!'", [$like])
                ->orWhereRaw("email like ? escape '!'", [$like]);
        });
    }
}
