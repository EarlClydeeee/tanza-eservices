<?php

namespace App\Http\Controllers\Treasury;

use App\Http\Controllers\Controller;
use App\Models\Bill;
use App\Models\Payment;
use App\Services\PaymentProcessor;
use Illuminate\Http\Request;

class BillController extends Controller
{
    public function index(Request $request)
    {
        $search = strtoupper(trim((string) $request->query('q')));
        $status = in_array($request->query('status'), ['unpaid', 'paid', 'void'], true) ? $request->query('status') : null;
        $bills = Bill::with('request', 'service')
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('account_number', $search)->orWhereHas('request', fn ($r) => $r->where('reference', $search))))
            ->latest('id')->paginate(25)->withQueryString();

        return view('treasury.bills', ['bills' => $bills, 'search' => $search, 'status' => $status, 'review' => Payment::with('bill.request')->where('status', 'review')->latest('id')->get()]);
    }

    public function show(Bill $bill)
    {
        return view('treasury.bill', ['bill' => $bill->load('request', 'service', 'payments.recorder')]);
    }

    public function record(Request $request, Bill $bill, PaymentProcessor $payments)
    {
        $data = $request->validate([
            'or_number' => 'required|string|max:40|unique:payments,or_number',
            'method' => 'required|in:Cash,Check',
        ], ['or_number.required' => 'Enter the official receipt number.', 'or_number.unique' => 'This receipt number is already used.']);
        $payments->recordCounterPayment($bill, $request->user(), $data['or_number'], $data['method']);

        return back()->with('toast', 'Payment recorded.');
    }
}
