<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Office;
use App\Models\User;
use App\Services\StaffAccounts;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class StaffController extends Controller
{
    public function index()
    {
        return view('admin.staff', [
            'staff' => User::with('office')->where('role', '!=', Role::Resident)->orderBy('name')->get(),
            'offices' => Office::orderBy('name')->get(),
            'roles' => [Role::Staff, Role::Treasury, Role::Admin],
        ]);
    }

    public function store(Request $request, StaffAccounts $accounts)
    {
        $request->merge(['email' => strtolower(trim((string) $request->input('email')))]);
        $data = $request->validate(['name' => 'required|string|max:120', 'email' => 'required|email|max:190|unique:users,email'] + $this->rules());
        $accounts->invite($data['name'], $data['email'], Role::from($data['role']), $data['office_id'] ?? null);

        return back()->with('toast', 'Account created. We emailed a link to set the password.');
    }

    public function update(Request $request, User $user)
    {
        $this->allow($request, $user);
        $data = $request->validate($this->rules());
        $user->fill(['role' => $data['role'], 'office_id' => $data['role'] === 'staff' ? $data['office_id'] : null, 'is_active' => $request->boolean('is_active')]);
        $changes = $user->getDirty();
        $user->save();
        AuditLog::record('staff.updated', 'user:'.$user->id, $changes);

        return back()->with('toast', 'Changes saved.');
    }

    /** For a lost phone. The person sets a new password and pairs a new device. */
    public function reset(Request $request, User $user, StaffAccounts $accounts)
    {
        $this->allow($request, $user);
        $accounts->reset($user);

        return back()->with('toast', 'Access reset. We emailed a new link.');
    }

    private function allow(Request $request, User $user): void
    {
        abort_if($user->isResident(), 404);
        abort_if($user->is($request->user()), 403, 'Ask another administrator to change your own account.');
    }

    private function rules(): array
    {
        return ['role' => ['required', Rule::in(['staff', 'treasury', 'admin'])], 'office_id' => 'nullable|required_if:role,staff|integer|exists:offices,id'];
    }
}
