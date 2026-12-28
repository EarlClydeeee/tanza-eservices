<?php

namespace App\Http\Controllers\Treasury;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Support\Csv;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class DailyController extends Controller
{
    public function show(Request $request)
    {
        return view('treasury.daily', $this->report($this->day($request)) + ['differences' => null]);
    }

    public function export(Request $request)
    {
        $day = $this->day($request);
        $rows = $this->report($day)['payments']->map(fn (Payment $p) => [
            $p->paid_at->format('Y-m-d H:i:s'), $p->bill->label, $p->bill->referenceText(), $p->gateway, $p->method, $p->gateway_reference ?? $p->or_number, $p->status, Money::decimal($p->amount_centavos), $p->currency,
        ]);

        return Csv::download("payments-{$day->toDateString()}.csv", ['paid_at', 'for', 'reference', 'channel', 'method', 'receipt_or_gateway_reference', 'status', 'amount', 'currency'], $rows);
    }

    /** Compares the gateway's own list for the day with ours. */
    public function compare(Request $request)
    {
        $request->validate(['file' => 'required|file|mimes:csv,txt|max:10240']);
        $day = $this->day($request);
        $report = $this->report($day);
        $rows = Csv::read($request->file('file')->getRealPath(), ['reference', 'amount']);
        if ($rows === null) {
            return back()->withErrors(['file' => 'The first row must have these columns: reference, amount.']);
        }
        $ours = $report['payments']->where('gateway', '!=', 'counter')->keyBy('gateway_reference');
        $differences = [];
        $seen = [];
        foreach ($rows as $row) {
            $payment = $ours->get($row['reference']);
            $amount = Money::parse($row['amount']);
            if (isset($seen[$row['reference']])) {
                $differences[] = [$row['reference'], 'Listed twice in the gateway file.'];
            } elseif (! $payment) {
                $differences[] = [$row['reference'], 'In the gateway file, but not in our records for this day.'];
            } elseif ($amount !== $payment->amount_centavos) {
                $differences[] = [$row['reference'], 'Gateway says '.$row['amount'].'. We have '.Money::decimal($payment->amount_centavos).'.'];
            }
            $seen[$row['reference']] = true;
        }
        foreach ($ours->keys()->diff(array_map('strval', array_keys($seen))) as $missing) {
            $differences[] = [$missing, 'In our records, but not in the gateway file.'];
        }

        return view('treasury.daily', $report + ['differences' => $differences]);
    }

    private function day(Request $request): CarbonImmutable
    {
        $data = $request->validate(['date' => 'nullable|date_format:Y-m-d']);

        return isset($data['date']) ? CarbonImmutable::parse($data['date']) : CarbonImmutable::today();
    }

    /** @return array{day: CarbonImmutable, payments: Collection, totals: Collection, total: int} */
    private function report(CarbonImmutable $day): array
    {
        $payments = Payment::with('bill.request')->whereIn('status', ['paid', 'review'])
            ->where('paid_at', '>=', $day)->where('paid_at', '<', $day->addDay())->orderBy('paid_at')->get();
        $paid = $payments->where('status', 'paid');

        return [
            'day' => $day,
            'payments' => $payments,
            'totals' => $paid->groupBy(fn ($p) => $p->gateway === 'counter' ? "Counter, {$p->method}" : "Online, {$p->method}")->map(fn ($g) => ['count' => $g->count(), 'sum' => $g->sum('amount_centavos')]),
            'total' => $paid->sum('amount_centavos'),
        ];
    }
}
