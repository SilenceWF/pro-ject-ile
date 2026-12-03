<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\User;
use App\Models\WikiSpace;
use App\Services\Audit;
use App\Support\Slug;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Admin → Wiki: company spaces, who reads them and who writes in them. */
class WikiSpaceController extends Controller
{
    private const RESERVED = ['search', 'files', 'titles.json', 'new'];

    public function index()
    {
        return view('admin.wiki', [
            'spaces' => WikiSpace::whereNull('project_id')->withCount('pages')->with('members')->orderBy('sort_order')->orderBy('id')->get(),
            'projectSpaces' => WikiSpace::whereNotNull('project_id')->withCount('pages')->with('project')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['key'] = ($data['key'] ?? null) ?: Slug::make($data['name_el'], '-', 40);
        abort_if(in_array($data['key'], self::RESERVED, true) || WikiSpace::where('key', $data['key'])->exists(), 422, __('wiki.admin.key_taken'));
        $space = WikiSpace::create([
            'key' => $data['key'], 'name' => array_filter(['el' => $data['name_el'], 'en' => $data['name_en'] ?? null]),
            'description' => $data['description'] ?? null, 'color' => strtoupper($data['color']), 'visibility' => $data['visibility'],
            'sort_order' => (int) WikiSpace::max('sort_order') + 1, 'created_by' => $request->user()->id,
        ]);
        Audit::log('wiki.space_created', $space, ['key' => $space->key, 'visibility' => $space->visibility]);

        return redirect()->route('admin.wiki.edit', $space)->with('status', __('wiki.admin.created'));
    }

    public function edit(WikiSpace $space)
    {
        abort_if($space->project_id !== null, 404);

        return view('admin.wiki-space', [
            'space' => $space->load('members'),
            'users' => User::where('is_active', true)->orderBy('name')->get(['id', 'name', 'email']),
            'departments' => Department::orderBy('sort_order')->get(),
        ]);
    }

    public function update(Request $request, WikiSpace $space)
    {
        abort_if($space->project_id !== null, 404);
        $data = $this->validated($request, $space);
        $members = $request->validate([
            'members' => 'array', 'members.*.type' => 'required|in:user,department', 'members.*.id' => 'required|integer', 'members.*.role' => 'required|in:editor,reader',
        ])['members'] ?? [];
        $before = ['visibility' => $space->visibility, 'members' => $space->members->map->only(['member_type', 'member_id', 'role'])->all()];

        $space->update([
            'name' => array_filter(['el' => $data['name_el'], 'en' => $data['name_en'] ?? null]), 'description' => $data['description'] ?? null,
            'color' => strtoupper($data['color']), 'visibility' => $data['visibility'],
        ]);
        $space->members()->delete();
        foreach ($members as $m) {
            $exists = $m['type'] === 'user' ? User::whereKey($m['id'])->exists() : Department::whereKey($m['id'])->exists();
            if ($exists) {
                $space->members()->firstOrCreate(['member_type' => $m['type'], 'member_id' => (int) $m['id']], ['role' => $m['role']]);
            }
        }
        Audit::log('wiki.space_updated', $space, ['before' => $before, 'after' => [
            'visibility' => $space->visibility, 'members' => $space->members()->get()->map->only(['member_type', 'member_id', 'role'])->all(),
        ]]);

        return back()->with('status', __('ui.saved'));
    }

    public function destroy(WikiSpace $space)
    {
        abort_if($space->project_id !== null || $space->pages()->withTrashed()->exists(), 422, __('wiki.admin.not_empty'));
        Audit::log('wiki.space_deleted', $space, ['key' => $space->key]);
        $space->delete();

        return redirect()->route('admin.wiki.index')->with('status', __('wiki.admin.deleted'));
    }

    private function validated(Request $request, ?WikiSpace $space = null): array
    {
        return $request->validate([
            'name_el' => 'required|string|max:120', 'name_en' => 'nullable|string|max:120', 'description' => 'nullable|string|max:1000',
            'key' => [$space ? 'prohibited' : 'nullable', 'string', 'max:40', 'regex:/^[a-z0-9][a-z0-9_-]*$/', Rule::unique('wiki_spaces', 'key')],
            'color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'], 'visibility' => ['required', Rule::in(WikiSpace::VISIBILITIES)],
        ]);
    }
}
