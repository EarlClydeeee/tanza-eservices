<?php

namespace App\Http\Controllers;

use App\Contracts\PaymentGateway;
use App\Drivers\FakeGateway;
use App\Models\Payment;
use App\Services\PaymentProcessor;
use Illuminate\Http\Request;

/** The pretend payment page. It is unreachable once a real gateway is set. */
class FakeGatewayController extends Controller
{
    public function show(Payment $payment)
    {
        $this->gateway();

        return view('public.fake-gateway', ['payment' => $payment->load('bill')]);
    }

    public function send(Request $request, Payment $payment, PaymentProcessor $payments)
    {
        $data = $request->validate(['result' => 'required|in:paid,failed', 'method' => 'required|in:GCash,Maya,Card,Bank transfer']);
        $payments->handleWebhook($this->gateway()->webhook($payment, $data['result'], $data['method']));

        return redirect()->route('bill', $payment->bill);
    }

    private function gateway(): FakeGateway
    {
        $gateway = app()->isProduction() ? null : app(PaymentGateway::class);
        abort_unless($gateway instanceof FakeGateway, 404);

        return $gateway;
    }
}
