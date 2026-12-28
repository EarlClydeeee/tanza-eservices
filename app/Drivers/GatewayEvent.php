<?php

namespace App\Drivers;

/** A verified message from the payment gateway. */
final readonly class GatewayEvent
{
    public function __construct(
        public string $id,
        public string $paymentUuid,
        public string $reference,
        public string $status, // paid or failed
        public int $amountCentavos,
        public string $currency,
        public ?string $method,
        public array $payload,
    ) {}
}
