<?php

namespace App\Listeners;

use App\Models\Order;
use Illuminate\Auth\Events\Verified;

/**
 * Once a user has proven they own their email address, attach the orders that
 * address placed as a guest, so they show in the order history. Done on
 * verification rather than registration: anyone can type someone else's email
 * into the register form, but only the owner can open the verification link.
 */
class LinkGuestOrders
{
    public function handle(Verified $event): void
    {
        $user = $event->user;

        Order::whereNull('user_id')
            ->whereRaw('LOWER(customer_email) = ?', [mb_strtolower(trim($user->email))])
            ->update(['user_id' => $user->getKey()]);
    }
}
