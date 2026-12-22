<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of the stock log: what changed, why, and the size's stock afterwards.
 */
class StockMovement extends Model
{
    public const CHECKOUT = 'checkout';

    public const CANCEL = 'cancel';

    public const ADMIN = 'admin';

    protected $fillable = ['product_id', 'size', 'change', 'stock_after', 'reason', 'order_id', 'user_id'];

    protected $casts = ['change' => 'integer', 'stock_after' => 'integer'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
