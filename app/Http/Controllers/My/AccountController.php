<?php

namespace App\Http\Controllers\My;

use App\Enums\RequestStatus as S;
use App\Http\Controllers\Controller;
use App\Models\Bill;
use App\Models\Document;
use Illuminate\Http\Request;

class AccountController extends Controller
{
    public function overview(Request $request)
    {
        $open = $request->user()->requests()->whereNull('closed_at')->latest('id')->get();

        return view('my.overview', [
            'resident' => $request->user()->resident,
            'open' => $open,
            'todo' => $open->whereIn('status', [S::Returned, S::ForPayment, S::Ready]),
        ]);
    }

    public function payments(Request $request)
    {
        $bills = Bill::with('request')->where('status', '!=', 'void')
            ->where(fn ($q) => $q->where('user_id', $request->user()->id)->orWhereHas('payments', fn ($p) => $p->where('user_id', $request->user()->id)->where('status', 'paid')))
            ->latest('id')->get();

        return view('my.payments', ['unpaid' => $bills->where('status', 'unpaid'), 'paid' => $bills->where('status', 'paid')]);
    }

    public function documents(Request $request)
    {
        return view('my.documents', ['documents' => Document::with('request')->where('user_id', $request->user()->id)->whereNull('purged_at')->latest()->paginate(30)]);
    }

    public function notifications(Request $request)
    {
        return view('my.notifications', ['notices' => $request->user()->notices()->where('channel', 'app')->latest('id')->paginate(30)]);
    }

    public function readAll(Request $request)
    {
        $request->user()->notices()->whereNull('read_at')->update(['read_at' => now()]);

        return back();
    }
}
