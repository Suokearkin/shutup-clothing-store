<?php

namespace App\Support;

class Like
{
    /**
     * Escape LIKE wildcards in user input and wrap it for a "contains" match.
     * Use with: whereRaw("column like ? escape '!'", [Like::contains($term)]).
     */
    public static function contains(string $term): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';
    }
}
