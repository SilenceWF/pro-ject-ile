<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\User;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $q = trim((string) $request->query('q'));
        $department = $request->query('department');

        return view('admin.users', [
            'users' => User::query()->with('departments')
                ->when($q !== '', fn ($u) => $u->where(fn ($u) => $u->where('name', 'like', "%$q%")->orWhere('email', 'like', "%$q%")))
                ->when(is_numeric($department), fn ($u) => $u->whereHas('departments', fn ($d) => $d->where('departments.id', $department)))
                ->when($department === 'none', fn ($u) => $u->whereDoesntHave('departments'))
                ->when(! $request->boolean('inactive'), fn ($u) => $u->where('is_active', true))
                ->orderBy('name')->paginate(50)->withQueryString(),
            'departments' => Department::orderBy('sort_order')->get(),
            'q' => $q,
        ]);
    }

    public function create()
    {
        return view('admin.user-form', ['user' => new User(['role' => 'member', 'is_active' => true]), 'departments' => Department::orderBy('sort_order')->get()]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $user = User::create($data['user']);
        $user->departments()->sync($data['departments']);
        Audit::log('user.created', $user, ['role' => $user->role, 'departments' => array_keys($data['departments'])]);

        return redirect()->route('admin.users.index')->with('status', __('admin.users.created', ['name' => $user->name]));
    }

    public function edit(User $user)
    {
        return view('admin.user-form', ['user' => $user->load('departments'), 'departments' => Department::orderBy('sort_order')->get()]);
    }

    public function update(Request $request, User $user)
    {
        $data = $this->validated($request, $user);
        if ($user->id === $request->user()->id && ($data['user']['role'] !== 'admin' || ! $data['user']['is_active'])) {
            return back()->withErrors(['role' => __('admin.users.not_yourself')]);
        }
        $before = ['role' => $user->role, 'is_active' => $user->is_active, 'departments' => $user->departments()->pluck('departments.id')->all()];
        $user->update($data['user']);
        $user->departments()->sync($data['departments']);
        Audit::log('user.updated', $user, ['before' => $before, 'after' => [
            'role' => $user->role, 'is_active' => $user->is_active, 'departments' => array_keys($data['departments']),
        ]]);

        return redirect()->route('admin.users.index')->with('status', __('ui.saved'));
    }

    private function validated(Request $request, ?User $user = null): array
    {
        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);
        $v = $request->validate([
            'name' => 'required|string|max:120',
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($user?->id)],
            'job_title' => 'nullable|string|max:120',
            'role' => ['required', Rule::in(User::ROLES)],
            'is_active' => 'boolean',
            'departments' => 'array',
            'departments.*' => 'exists:departments,id',
            'leads' => 'array',
        ]);
        $leads = array_map('intval', (array) ($v['leads'] ?? []));
        $departments = [];
        foreach ((array) ($v['departments'] ?? []) as $id) {
            $departments[(int) $id] = ['is_lead' => in_array((int) $id, $leads, true)];
        }

        return [
            'user' => ['name' => $v['name'], 'email' => $v['email'], 'job_title' => $v['job_title'] ?? null, 'role' => $v['role'], 'is_active' => $request->boolean('is_active')],
            'departments' => $departments,
        ];
    }
}
