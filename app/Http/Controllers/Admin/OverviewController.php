<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Resident;
use App\Models\Service;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OverviewController extends Controller
{
    public function index()
    {
        // The pilot targets in PLAN.md section 10.
        $started = AuditLog::where('action', 'application.started')->distinct()->count('subject');
        $sent = DB::table('audit_logs as a')->where('a.action', 'application.started')
            ->join('requests as r', DB::raw('r.submission_key::text'), '=', 'a.subject')->distinct()->count('a.subject');
        $first = DB::table('requests as r')->joinSub(
            DB::table('request_history')->whereIn('status', ['for_payment', 'ready', 'completed', 'declined', 'returned'])->selectRaw('request_id, min(created_at) as decided_at')->groupBy('request_id'),
            'h', 'h.request_id', '=', 'r.id');
        $decided = (clone $first)->count();
        $total = DB::table('requests')->count();

        return view('admin.overview', [
            'counts' => ['Staff accounts' => User::where('role', '!=', Role::Resident)->where('is_active', true)->count(), 'Residents' => Resident::count(), 'To verify' => Resident::whereNull('verified_at')->count(), 'Services online' => Service::where('online', true)->count()],
            'targets' => [
                ['Started applications that were sent', $this->percent($sent, $started), 'At least 80%'],
                ['First decision by the due date', $this->percent((clone $first)->whereRaw('h.decided_at::date <= r.due_on')->count(), $decided), 'At least 90%'],
                ['Requests returned for fixes', $this->percent(DB::table('request_history')->where('status', 'returned')->distinct()->count('request_id'), $total), 'Below 20%'],
            ],
        ]);
    }

    public function audit(Request $request)
    {
        $search = trim((string) $request->query('q'));

        return view('admin.audit', [
            'search' => $search,
            'logs' => AuditLog::with('user')->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('subject', $search)->orWhere('action', $search)->orWhereHas('user', fn ($u) => $u->where('email', strtolower($search)))))
                ->latest('id')->paginate(50)->withQueryString(),
        ]);
    }

    private function percent(int $part, int $whole): string
    {
        return $whole === 0 ? 'No data yet' : round($part / $whole * 100).'%';
    }
}
