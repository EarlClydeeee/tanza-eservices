<?php

namespace App\Contracts;

use App\Drivers\GatewayEvent;
use App\Models\Payment;
use Illuminate\Http\Request;

interface PaymentGateway
{
    public function name(): string;

    /** Returns the gateway page where the resident pays. */
    public function checkoutUrl(Payment $payment): string;

    /** Returns null when the signature is not valid. */
    public function verify(Request $request): ?GatewayEvent;
}
