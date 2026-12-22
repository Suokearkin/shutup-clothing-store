<?php

namespace App\Services;

class CartService
{
    /**
     * Cart total (in dollars) at or above which shipping is free.
     */
    public const FREE_SHIPPING_THRESHOLD = 75.0;

    /**
     * Flat shipping rate (in dollars) charged below the free-shipping threshold.
     */
    public const FLAT_SHIPPING_RATE = 5.0;

    /**
     * Maximum quantity allowed for a single cart line item.
     */
    public const MAX_ITEM_QUANTITY = 20;

    /**
     * URL-safe identifier for a cart line. Sizes are free text (e.g. "S/M"), so
     * the raw "handle|size" can't be used in a /cart/{key} path; a hash can.
     */
    public static function lineKey(string $handle, ?string $size): string
    {
        return md5($handle.'|'.($size ?? ''));
    }

    /**
     * Shipping cost for a given cart subtotal: free at/above the threshold,
     * a flat rate below it, and free for an empty cart (subtotal 0).
     */
    public static function shippingFor(float $total): float
    {
        if ($total <= 0 || $total >= self::FREE_SHIPPING_THRESHOLD) {
            return 0.0;
        }

        return self::FLAT_SHIPPING_RATE;
    }
}
