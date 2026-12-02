<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class DepartmentController extends Controller
{
    public function index()
    {
        return view('admin.departments', [
            'departments' => Department::orderBy('sort_order')->with(['users' => fn ($u) => $u->where('is_active', true)])->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['sort_order'] = (int) Department::max('sort_order') + 1;
        $department = Department::create($data);
        Audit::log('department.created', $department, ['key' => $department->key]);

        return back()->with('status', __('ui.saved'));
    }

    public function update(Request $request, Department $department)
    {
        $department->update($this->validated($request, $department));
        Audit::log('department.updated', $department, ['key' => $department->key, 'notify_email' => $department->notify_email]);

        return back()->with('status', __('ui.saved'));
    }

    public function destroy(Department $department)
    {
        Audit::log('department.deleted', $department, ['key' => $department->key, 'name' => $department->label()]);
        $department->delete();

        return back()->with('status', __('ui.saved'));
    }

    private function validated(Request $request, ?Department $department = null): array
    {
        $request->merge(['key' => Str::slug((string) ($request->input('key') ?: $request->input('name_el') ?: $request->input('name_en')), '-')]);
        $v = $request->validate([
            'key' => ['required', 'max:40', Rule::unique('departments', 'key')->ignore($department?->id)],
            'name_el' => 'required_without:name_en|nullable|string|max:80',
            'name_en' => 'required_without:name_el|nullable|string|max:80',
            'color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'notify_email' => 'nullable|email|max:190',
        ]);

        return [
            'key' => $v['key'],
            'name' => array_filter(['el' => $v['name_el'] ?? null, 'en' => $v['name_en'] ?? null]),
            'color' => strtoupper($v['color']),
            'notify_email' => $v['notify_email'] ? Str::lower($v['notify_email']) : null,
        ];
    }
}
