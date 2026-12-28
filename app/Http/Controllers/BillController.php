<?php

namespace App\Http\Controllers;

use App\Models\Bill;
use App\Models\Service;
use App\Services\PaymentProcessor;
use Illuminate\Http\Request;

class BillController extends Controller
{
    public function lookup(Service $service)
    {
        abort_unless($service->acceptsBills(), 404);

        return view('public.bill-lookup', ['service' => $service, 'searched' => false, 'bills' => collect()]);
    }

    public function find(Request $request, Service $service)
    {
        abort_unless($service->acceptsBills(), 404);
        $data = $request->validate(['account_number' => 'required|string|max:60'], ['required' => 'Enter the number on your bill.']);
        $bills = Bill::where('service_id', $service->id)->where('account_number', strtoupper(trim($data['account_number'])))
            ->where('status', 'unpaid')->orderBy('due_on')->get();

        return view('public.bill-lookup', ['service' => $service, 'searched' => true, 'bills' => $bills, 'account' => $data['account_number']]);
    }

    public function show(Request $request, Bill $bill)
    {
        $this->allow($request, $bill);

        return view('public.bill', ['bill' => $bill->load('request', 'service'), 'latest' => $bill->payments()->latest('id')->first()]);
    }

    public function pay(Request $request, Bill $bill, PaymentProcessor $payments)
    {
        $this->allow($request, $bill);

        return redirect()->away($payments->start($bill, $request->user()));
    }

    /** Request bills belong to one resident. Tax bills are open to anyone who has the number. */
    private function allow(Request $request, Bill $bill): void
    {
        abort_if($bill->user_id !== null && $bill->user_id !== $request->user()?->id, 404);
    }
}
