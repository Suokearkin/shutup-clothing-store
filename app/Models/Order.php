<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    protected $fillable = [
        'user_id',
        'customer_name',
        'customer_email',
        'address',
        'total',
        'status',
    ];

    public const STATUSES = ['pending', 'shipped', 'delivered', 'cancelled'];

    /**
     * Allowed forward moves. Delivered and cancelled are final: delivered
     * orders can't move backwards, and a cancelled order has already been
     * restocked, so reopening it would need stock to be taken again.
     */
    public const TRANSITIONS = [
        'pending' => ['shipped', 'cancelled'],
        'shipped' => ['delivered', 'cancelled'],
        'delivered' => [],
        'cancelled' => [],
    ];

    public function canTransitionTo(string $status): bool
    {
        return in_array($status, self::TRANSITIONS[$this->status] ?? [], true);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
