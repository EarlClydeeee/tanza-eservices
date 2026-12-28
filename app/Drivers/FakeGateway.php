<?php

namespace App\Drivers;

use App\Contracts\PaymentGateway;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use RuntimeException;

/** Stands in for a real gateway. It signs its messages, so the real checks still run. */
class FakeGateway implements PaymentGateway
{
    public function name(): string
    {
        return 'fake';
    }

    public function checkoutUrl(Payment $payment): string
    {
        return URL::temporarySignedRoute('fake-gateway.show', now()->addMinutes(30), $payment);
    }

    public function verify(Request $request): ?GatewayEvent
    {
        $expected = $this->sign($request->getContent());
        if (! hash_equals($expected, (string) $request->header('X-Signature'))) {
            return null;
        }
        $data = json_decode($request->getContent(), true);
        foreach (['event_id', 'payment', 'reference', 'status', 'amount', 'currency'] as $key) {
            if (! isset($data[$key])) {
                return null;
            }
        }

        return new GatewayEvent($data['event_id'], $data['payment'], $data['reference'], $data['status'], (int) $data['amount'], $data['currency'], $data['method'] ?? null, $data);
    }

    public function sign(string $body): string
    {
        $secret = (string) config('tanza.payments.fake_secret');
        if ($secret === '') {
            throw new RuntimeException('TANZA_FAKE_WEBHOOK_SECRET is not set.');
        }

        return hash_hmac('sha256', $body, $secret);
    }

    /** Builds the webhook the gateway would send. */
    public function webhook(Payment $payment, string $status, string $method = 'GCash', array $override = []): Request
    {
        $body = json_encode($override + [
            'event_id' => 'evt_'.Str::random(20),
            'payment' => $payment->uuid,
            'reference' => 'FAKE-'.strtoupper(Str::random(10)),
            'status' => $status,
            'amount' => $payment->amount_centavos,
            'currency' => 'PHP',
            'method' => $method,
        ]);

        return Request::create('/webhooks/payments', 'POST', server: ['HTTP_X_SIGNATURE' => $this->sign($body), 'CONTENT_TYPE' => 'application/json'], content: $body);
    }
}
