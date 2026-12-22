<!DOCTYPE html>
<html>
<body style="font-family: Helvetica, Arial, sans-serif; color: #111; margin: 0; padding: 24px;">
    <h1 style="font-size: 18px; font-weight: 500;">Thank you, {{ $order->customer_name }}</h1>
    <p style="font-size: 13px; color: #8c8c8c;">
        Your order #{{ $order->id }} has been placed.
    </p>

    <table style="width: 100%; border-collapse: collapse; margin-top: 16px;">
        @foreach ($order->items as $item)
            <tr>
                <td style="padding: 6px 0; font-size: 12px; border-bottom: 1px solid #eee;">
                    {{ $item->title }}
                    @if ($item->size)
                        ({{ $item->size }})
                    @endif
                    &times; {{ $item->quantity }}
                </td>
                <td style="padding: 6px 0; font-size: 12px; text-align: right; border-bottom: 1px solid #eee;">
                    ${{ number_format($item->price * $item->quantity, 2) }}
                </td>
            </tr>
        @endforeach
        <tr>
            <td style="padding: 6px 0; font-size: 12px; border-bottom: 1px solid #eee;">Shipping</td>
            <td style="padding: 6px 0; font-size: 12px; text-align: right; border-bottom: 1px solid #eee;">
                {{ $shipping > 0 ? '$' . number_format($shipping, 2) : 'Free' }}
            </td>
        </tr>
        <tr>
            <td style="padding: 10px 0; font-size: 13px; font-weight: 500;">Total</td>
            <td style="padding: 10px 0; font-size: 13px; font-weight: 500; text-align: right;">
                ${{ number_format($order->total, 2) }}
            </td>
        </tr>
    </table>

    <p style="margin-top: 20px;">
        <a href="{{ $order->trackingUrl() }}" style="font-size: 12px; color: #111;">View your order online</a>
    </p>

    <p style="font-size: 11px; color: #8c8c8c; margin-top: 24px;">
        Shipping to: {{ $order->address }}
    </p>
</body>
</html>
