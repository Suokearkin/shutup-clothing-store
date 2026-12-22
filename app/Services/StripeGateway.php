<?php

namespace App\Services;

use Stripe\Event;
use Stripe\Exception\SignatureVerificationException;
use Stripe\StripeClient;
use Stripe\Webhook;

/**
 * The only place that talks to Stripe, so tests can swap it for a fake.
 * With no STRIPE_SECRET configured it reports itself disabled and checkout
 * falls back to the demo flow (no payment taken).
 */
class StripeGateway
{
    /** Stripe requires 30 minutes at least; a little extra covers clock and latency. */
    public const SESSION_MINUTES = 35;

    public function enabled(): bool
    {
        return filled(config('services.stripe.secret'));
    }

    /**
     * @param  array<string, mixed>  $params  Checkout Session parameters
     * @return object{id: string, url: string}
     */
    public function createCheckoutSession(array $params): object
    {
        return $this->client()->checkout->sessions->create($params);
    }

    public function expireSession(string $sessionId): void
    {
        $this->client()->checkout->sessions->expire($sessionId);
    }

    /**
     * Verify the Stripe-Signature header against the raw body and parse the event.
     *
     * @throws SignatureVerificationException
     * @throws \UnexpectedValueException
     */
    public function constructEvent(string $payload, ?string $signatureHeader): Event
    {
        $secret = config('services.stripe.webhook_secret');

        if (blank($secret)) {
            throw new \UnexpectedValueException('STRIPE_WEBHOOK_SECRET is not configured.');
        }

        return Webhook::constructEvent($payload, (string) $signatureHeader, $secret);
    }

    private function client(): StripeClient
    {
        return new StripeClient(config('services.stripe.secret'));
    }
}
