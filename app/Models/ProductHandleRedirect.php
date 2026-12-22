<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A former handle (URL slug) of a product, kept so old links keep working.
 */
class ProductHandleRedirect extends Model
{
    protected $fillable = ['product_id', 'handle'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
