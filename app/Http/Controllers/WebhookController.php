<?php

namespace App\Http\Controllers;

use App\Services\PaymentProcessor;
use Illuminate\Http\Request;

class WebhookController extends Controller
{
    public function __invoke(Request $request, PaymentProcessor $payments)
    {
        $result = $payments->handleWebhook($request);

        return $result === null ? response()->json(['error' => 'invalid signature'], 400) : response()->json(['result' => $result]);
    }
}
