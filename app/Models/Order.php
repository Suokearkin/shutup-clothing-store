<?php

namespace App\Models;

use App\Support\Like;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\URL;

class Order extends Model
{
    /** How long the link in an order email keeps working. */
    public const TRACKING_LINK_DAYS = 90;

    /**
     * Signed link to this order's page, for order emails. Orders have no login,
     * so the signature is what lets a guest open it from another browser.
     */
    public function trackingUrl(): string
    {
        return URL::temporarySignedRoute('cart.confirmation', now()->addDays(self::TRACKING_LINK_DAYS), ['order' => $this->id]);
    }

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

    public function scopeWithStatus(Builder $query, ?string $status): Builder
    {
        return in_array($status, self::STATUSES, true) ? $query->where('status', $status) : $query;
    }

    /**
     * Match an order number ("42" or "#42") or part of the customer's name or email.
     */
    public function scopeSearch(Builder $query, string $term): Builder
    {
        $term = trim($term);
        if ($term === '') {
            return $query;
        }

        $like = Like::contains($term);
        $number = ltrim($term, '#');

        return $query->where(function (Builder $q) use ($like, $number) {
            if ($number !== '' && ctype_digit($number)) {
                $q->orWhere('id', (int) $number);
            }
            $q->orWhereRaw("customer_name like ? escape '!'", [$like])
                ->orWhereRaw("customer_email like ? escape '!'", [$like]);
        });
    }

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
