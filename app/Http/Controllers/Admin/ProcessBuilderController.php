<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Process;
use App\Processes\Definition;
use App\Processes\Schema;
use App\Services\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Admin → Processes → builder. Admins edit a draft (saved automatically) and publish it as a new
 * version; requests already running keep the version they started with.
 */
class ProcessBuilderController extends Controller
{
    public function __construct(private Schema $schema) {}

    public function create()
    {
        return view('admin.process-create', [
            'processes' => Process::whereNotNull('current_version_id')->orderBy('id')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name_el' => 'required|string|max:120',
            'name_en' => 'nullable|string|max:120',
            'key' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9][a-z0-9_-]*$/', Rule::unique('processes', 'key')],
            'from' => 'nullable|string|exists:processes,key',
        ]);
        $name = array_filter(['el' => trim($data['name_el']), 'en' => trim((string) ($data['name_en'] ?? ''))]);
        $source = isset($data['from']) ? Process::where('key', $data['from'])->first() : null;

        $draft = $source ? $source->draftOrCurrent() : self::blank();
        $draft['key'] = $data['key'];
        $draft['name'] = $name;
        $draft['numbering'] = strtoupper(substr(preg_replace('/[^a-z0-9]/', '', $data['key']), 0, 3) ?: 'REQ').'-{YYYY}-{###}';

        $process = Process::create([
            'key' => $data['key'], 'name' => $name, 'is_active' => false,
            'draft' => $draft, 'draft_rev' => 1, 'draft_by' => $request->user()->id, 'draft_updated_at' => now(),
        ]);
        Audit::log('process.created', $process, ['from' => $source?->key]);

        return redirect()->route('admin.processes.builder', $process);
    }

    public function edit(Process $process)
    {
        $draft = $process->draftOrCurrent();
        $draft['key'] = $process->key;
        $this->schema->normalise($draft, $this->departmentKeys(), $process->key, app()->getLocale());

        return view('admin.process-builder', [
            'process' => $process->load('draftAuthor'),
            'draft' => $draft,
            'issues' => $this->schema->issues(),
            'published' => $process->isPublished() ? $process->definition()->d : null,
            'departments' => Department::orderBy('sort_order')->orderBy('id')->get()->map(fn ($d) => [
                'key' => $d->key, 'label' => $d->label(), 'color' => $d->color,
            ])->values(),
            'openRequests' => $process->isPublished() ? $process->projects()->whereIn('request_status', ['new', 'active', 'info'])->count() : 0,
        ]);
    }

    /** Autosave. Answers with the new revision and the problems still to fix. */
    public function save(Request $request, Process $process): JsonResponse
    {
        $data = $request->validate(['definition' => 'required|array', 'rev' => 'required|integer|min:0']);
        abort_if(strlen((string) json_encode($data['definition'])) > 512 * 1024, 413);

        return DB::transaction(function () use ($request, $process, $data) {
            $process = Process::lockForUpdate()->findOrFail($process->id);
            if ((int) $data['rev'] !== (int) $process->draft_rev) {
                return response()->json(['message' => __('admin.builder.conflict', [
                    'name' => $process->draftAuthor?->name ?? '—', 'time' => local_dt($process->draft_updated_at, 'H:i'),
                ])], 409);
            }
            $definition = $data['definition'];
            $definition['key'] = $process->key;
            $process->forceFill([
                'draft' => $definition, 'draft_rev' => $process->draft_rev + 1,
                'draft_by' => $request->user()->id, 'draft_updated_at' => now(),
            ])->save();
            $this->schema->normalise($definition, $this->departmentKeys(), $process->key, app()->getLocale());

            return response()->json([
                'rev' => $process->draft_rev,
                'issues' => $this->schema->issues(),
                'saved_at' => local_dt($process->draft_updated_at, 'H:i'),
            ]);
        });
    }

    /** The real request form, built from the draft (nothing can be submitted). */
    public function preview(Request $request, Process $process)
    {
        $data = $request->validate(['definition' => 'required|array']);
        $raw = $data['definition'];
        $raw['key'] = $process->key;
        [$definition] = $this->schema->normalise($raw, $this->departmentKeys(), $process->key, app()->getLocale());
        $definition['steps'] = array_values(array_filter($definition['steps'], fn ($s) => $s['fields'] !== []));
        if ($definition['steps'] === []) {
            return response('<p class="text-muted">'.e(__('process.schema.no_steps', [], app()->getLocale())).'</p>');
        }

        return view('requests.partials.form-body', ['def' => new Definition($definition), 'process' => $process, 'preview' => true]);
    }

    public function publish(Request $request, Process $process)
    {
        abort_unless($process->hasDraft(), 404);
        $draft = $process->draft;
        $draft['key'] = $process->key;
        [$definition, $errors] = $this->schema->normalise($draft, $this->departmentKeys(), $process->key, app()->getLocale());
        if ($errors) {
            return back()->withErrors(array_column($this->schema->issues(), 'message'));
        }
        $first = ! $process->isPublished();
        $definition['coordinators'] = $first ? [] : ($process->definition()->d['coordinators'] ?? []);
        $before = $process->currentVersion?->version;

        DB::transaction(function () use ($request, $process, $definition, $first) {
            $process->publish($definition, 'admin', $request->user());
            $process->forceFill(['draft' => null, 'draft_rev' => $process->draft_rev + 1, 'draft_by' => null, 'draft_updated_at' => null]);
            if ($first && $request->boolean('activate')) {
                $process->is_active = true;
            }
            $process->save();
        });
        $version = $process->currentVersion->version;
        if ($version !== $before) {
            Audit::log('process.version', $process, ['from' => $before, 'to' => $version, 'via' => 'builder']);
        }

        return redirect()->route('admin.processes.show', $process)->with('status', __('admin.processes.saved', ['version' => $version]));
    }

    public function discard(Process $process)
    {
        abort_unless($process->isPublished(), 404);
        $process->forceFill(['draft' => null, 'draft_rev' => $process->draft_rev + 1, 'draft_by' => null, 'draft_updated_at' => null])->save();
        Audit::log('process.draft_discarded', $process);

        return redirect()->route('admin.processes.show', $process)->with('status', __('admin.builder.discarded'));
    }

    public function destroy(Process $process)
    {
        abort_if($process->isPublished(), 403);
        Audit::log('process.deleted', $process, ['key' => $process->key]);
        $process->delete();

        return redirect()->route('admin.processes.index')->with('status', __('admin.builder.deleted'));
    }

    private function departmentKeys(): array
    {
        return Department::pluck('key')->all();
    }

    /** A small working process to start from. */
    public static function blank(): array
    {
        return [
            'description' => null,
            'color' => '#F08A24',
            'due_days' => 7,
            'attachments' => true,
            'title_field' => 'title',
            'departments' => [],
            'steps' => [[
                'name' => ['el' => 'Στοιχεία αιτήματος', 'en' => 'Request details'],
                'fields' => [
                    ['key' => 'title', 'type' => 'text', 'label' => ['el' => 'Τίτλος', 'en' => 'Title'], 'required' => true, 'half' => false, 'options' => [], 'when' => null, 'departments' => 'all'],
                    ['key' => 'details', 'type' => 'textarea', 'label' => ['el' => 'Περιγραφή', 'en' => 'Description'], 'required' => false, 'half' => false, 'options' => [], 'when' => null, 'departments' => 'all'],
                ],
            ]],
            'stages' => [
                ['key' => 'submitted', 'name' => ['el' => 'Υποβολή', 'en' => 'Submitted'], 'ref' => null, 'owners' => ['coordinator']],
                ['key' => 'in_progress', 'name' => ['el' => 'Υλοποίηση', 'en' => 'In progress'], 'ref' => null, 'owners' => []],
                ['key' => 'done', 'name' => ['el' => 'Ολοκλήρωση', 'en' => 'Completed'], 'ref' => null, 'owners' => ['coordinator']],
            ],
            'decisions' => [
                ['key' => 'accepted', 'label' => ['el' => 'Αποδοχή', 'en' => 'Accepted'], 'rejects' => false],
                ['key' => 'rejected', 'label' => ['el' => 'Απόρριψη', 'en' => 'Rejected'], 'rejects' => true],
            ],
            'record' => ['title' => null, 'signatures' => []],
        ];
    }
}
