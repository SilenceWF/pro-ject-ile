<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\EntraCandidate;
use App\Models\User;
use App\Services\Audit;
use App\Services\EntraSync;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use RuntimeException;

/** The Microsoft 365 waiting list and the sync settings (admins). */
class EntraController extends Controller
{
    public function pending(Request $request)
    {
        $tab = $request->query('tab') === 'ignored' ? 'ignored' : 'pending';
        $departments = Department::orderBy('sort_order')->get();

        return view('admin.entra.pending', [
            'tab' => $tab,
            'candidates' => EntraCandidate::where('status', $tab)->orderBy('name')->get()
                ->each(fn (EntraCandidate $c) => $c->suggested = $this->suggest($c, $departments)),
            'counts' => EntraCandidate::query()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'departments' => $departments,
            'lastRun' => app(EntraSync::class)->lastRun(),
        ]);
    }

    /**
     * Add the selected people with a role. Each person joins the department picked on their row
     * (pre-filled from their Microsoft 365 department when it matches), plus any picked for everyone.
     */
    public function approve(Request $request)
    {
        $data = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer|exists:entra_candidates,id',
            'role' => ['required', Rule::in(User::ROLES)],
            'department' => 'array',
            'department.*' => 'nullable|exists:departments,id',
            'departments' => 'array',
            'departments.*' => 'exists:departments,id',
        ], ['ids.required' => __('admin.entra.pick_someone')]);

        $added = [];
        $skipped = [];
        DB::transaction(function () use ($data, &$added, &$skipped) {
            foreach (EntraCandidate::whereIn('id', $data['ids'])->where('status', 'pending')->get() as $c) {
                $address = Str::lower((string) $c->address());
                if (User::where('microsoft_id', $c->microsoft_id)->orWhere('email', $address)->exists()) {
                    $skipped[] = $c->name;
                    $c->delete();

                    continue;
                }

                $user = User::create([
                    'name' => $c->name, 'email' => $address ?: null, 'microsoft_id' => $c->microsoft_id,
                    'job_title' => $c->job_title, 'role' => $data['role'], 'is_active' => true,
                ]);
                $departments = array_filter(array_merge([$data['department'][$c->id] ?? null], $data['departments'] ?? []));
                $user->departments()->sync(array_map('intval', array_unique($departments)));

                Audit::log('user.created', $user, ['source' => 'microsoft_365', 'role' => $user->role, 'departments' => array_values($departments)]);
                Audit::log('entra.candidate_approved', $user, ['microsoft_id' => $c->microsoft_id, 'job_title' => $c->job_title]);
                $c->delete();
                $added[] = $user->name;
            }
        });

        $status = trans_choice('admin.entra.added', count($added), ['count' => count($added), 'names' => implode(', ', $added)]);
        if ($skipped) {
            $status .= ' '.__('admin.entra.already_there', ['names' => implode(', ', $skipped)]);
        }

        return back()->with('status', $status);
    }

    public function ignore(Request $request)
    {
        $ids = $request->validate(['ids' => 'required|array|min:1', 'ids.*' => 'integer'], ['ids.required' => __('admin.entra.pick_someone')])['ids'];
        foreach (EntraCandidate::whereIn('id', $ids)->where('status', 'pending')->get() as $c) {
            $c->update(['status' => 'ignored', 'decided_by_user_id' => $request->user()->id, 'decided_at' => now()]);
            Audit::log('entra.candidate_ignored', null, ['name' => $c->name, 'email' => $c->address(), 'microsoft_id' => $c->microsoft_id]);
        }

        return back()->with('status', __('admin.entra.ignored_done'));
    }

    public function restore(EntraCandidate $candidate)
    {
        $candidate->update(['status' => 'pending', 'decided_by_user_id' => null, 'decided_at' => null]);
        Audit::log('entra.candidate_restored', null, ['name' => $candidate->name, 'email' => $candidate->address()]);

        return back()->with('status', __('admin.entra.restored', ['name' => $candidate->name]));
    }

    public function settings(Request $request, Settings $settings)
    {
        $data = $request->validate(['exclusions' => 'nullable|string|max:5000']);
        $before = (array) $settings->get('entra_sync', []);
        $after = [
            'enabled' => $request->boolean('enabled'),
            'exclusions' => trim(str_replace("\r\n", "\n", (string) ($data['exclusions'] ?? ''))),
        ];
        $settings->set('entra_sync', $after);
        Audit::log('entra.settings_changed', null, ['before' => $before ?: null, 'after' => $after]);

        return redirect()->to(route('admin.settings').'#entra')->with('status', __('ui.saved'));
    }

    public function run(Request $request, EntraSync $sync)
    {
        $dry = $request->boolean('dry_run');
        if (! $dry && ! $sync->enabled()) {
            return redirect()->to(route('admin.settings').'#entra')->withErrors(['entra' => __('admin.entra.enable_first')]);
        }

        try {
            $report = $sync->run($dry, $request->boolean('force'), $request->user());
        } catch (RuntimeException $e) {
            return redirect()->to(route('admin.settings').'#entra')->withErrors(['entra' => $e->getMessage()]);
        }

        return redirect()->to(route('admin.settings').'#entra')->with('entra_report', $report)
            ->with('status', $dry ? __('admin.entra.dry_done') : __('admin.entra.done'));
    }

    /** The department whose name or key matches the Microsoft 365 "department" field, if any. */
    private function suggest(EntraCandidate $c, $departments): ?int
    {
        $hint = Str::lower(Str::ascii(trim((string) $c->department_hint)));
        if ($hint === '') {
            return null;
        }
        foreach ($departments as $d) {
            $names = array_map(fn ($n) => Str::lower(Str::ascii((string) $n)), array_merge([$d->key], array_values((array) $d->name)));
            foreach ($names as $n) {
                if ($n !== '' && (str_contains($hint, $n) || str_contains($n, $hint))) {
                    return $d->id;
                }
            }
        }

        return null;
    }
}
