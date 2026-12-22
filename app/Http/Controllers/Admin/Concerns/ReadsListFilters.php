<?php

namespace App\Http\Controllers\Admin\Concerns;

use Illuminate\Http\Request;

trait ReadsListFilters
{
    /**
     * A free-text query-string value. Anything that isn't a plain string
     * (e.g. ?q[]=x) counts as "no search" rather than causing an error.
     */
    protected function searchTerm(Request $request, string $key = 'q'): string
    {
        $value = $request->query($key);

        return is_string($value) ? mb_substr(trim($value), 0, 100) : '';
    }

    /**
     * A query-string value restricted to a known list; unknown values mean "all".
     *
     * @param  array<int, string>  $allowed
     */
    protected function choice(Request $request, string $key, array $allowed): ?string
    {
        $value = $request->query($key);

        return is_string($value) && in_array($value, $allowed, true) ? $value : null;
    }
}
