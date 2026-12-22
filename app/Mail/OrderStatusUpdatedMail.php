<?php

namespace App\Mail;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OrderStatusUpdatedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Order $order, public string $status)
    {
        $this->order->loadMissing('items');
    }

    public function envelope(): Envelope
    {
        $subject = $this->status === 'cancelled'
            ? "Your order #{$this->order->id} was cancelled"
            : "Your order #{$this->order->id} has shipped";

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.order-status-updated',
            with: ['status' => $this->status],
        );
    }
}
