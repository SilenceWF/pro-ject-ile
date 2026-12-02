<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Process;
use App\Models\User;
use App\Processes\Schema;
use App\Services\Audit;
use Illuminate\Http\Request;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/** Admin → Processes: coordinators, default tasks per department, versions, YAML in and out. */
class ProcessController extends Controller
{
    public function index()
    {
        return view('admin.processes', [
            'processes' => Process::with(['currentVersion', 'coordinators'])->orderBy('id')->get(),
        ]);
    }

    public function show(Process $process)
    {
        if (! $process->isPublished()) {
            return redirect()->route('admin.processes.builder', $process);
        }

        return view('admin.process', [
            'process' => $process->load(['coordinators', 'versions.creator']),
            'def' => $process->definition(),
            'users' => User::where('is_active', true)->orderBy('name')->get(['id', 'name', 'email']),
            'departments' => Department::get()->keyBy('key'),
            'counts' => $process->projects()->selectRaw('request_status, count(*) as n')->groupBy('request_status')->pluck('n', 'request_status'),
        ]);
    }

    public function coordinators(Request $request, Process $process)
    {
        $data = $request->validate(['users' => 'array', 'users.*' => 'exists:users,id']);
        $before = $process->coordinators()->pluck('users.id')->all();
        $process->coordinators()->sync($data['users'] ?? []);
        Audit::log('process.coordinators', $process, ['before' => $before, 'after' => array_map('intval', $data['users'] ?? [])]);

        return back()->with('status', __('ui.saved'));
    }

    public function toggle(Process $process)
    {
        abort_unless($process->isPublished(), 404);
        $process->update(['is_active' => ! $process->is_active]);
        Audit::log($process->is_active ? 'process.activated' : 'process.deactivated', $process);

        return back()->with('status', __('ui.saved'));
    }

    /**
     * Default tasks per department, one per line ("Greek | English" for both languages).
     * Saved as a new version; requests already running keep theirs.
     */
    public function tasks(Request $request, Process $process, Schema $schema)
    {
        abort_unless($process->isPublished(), 404);
        $data = $request->validate(['tasks' => 'array', 'tasks.*' => 'nullable|string|max:5000', 'default' => 'array']);
        $definition = $process->definition()->d;
        foreach ($definition['departments'] as &$dept) {
            $lines = array_filter(array_map('trim', preg_split('/\R/', (string) ($data['tasks'][$dept['key']] ?? ''))));
            $dept['tasks'] = array_values(array_map(function ($line) {
                [$el, $en] = array_pad(array_map('trim', explode('|', $line, 2)), 2, null);

                return array_filter(['el' => $el, 'en' => $en]);
            }, $lines));
            $dept['default'] = in_array($dept['key'], (array) ($data['default'] ?? []), true);
        }
        unset($dept);

        return $this->publish($request, $process, $definition, $schema);
    }

    public function upload(Request $request, Process $process, Schema $schema)
    {
        $request->validate(['file' => 'required|file|max:512|extensions:yaml,yml']);
        try {
            $raw = Yaml::parse((string) file_get_contents($request->file('file')->getRealPath()));
        } catch (ParseException $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        }
        if (! is_array($raw) || ($raw['key'] ?? null) !== $process->key) {
            return back()->withErrors(['file' => __('admin.processes.key_mismatch', ['key' => $process->key])]);
        }

        return $this->publish($request, $process, $raw, $schema);
    }

    public function download(Process $process)
    {
        abort_unless($process->isPublished(), 404);
        $d = $process->definition()->d;
        unset($d['coordinators']);

        return response(Yaml::dump($d, 8, 2, Yaml::DUMP_MULTI_LINE_LITERAL_BLOCK), 200, [
            'Content-Type' => 'application/x-yaml; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$process->key.'-v'.$process->currentVersion->version.'.yaml"',
        ]);
    }

    private function publish(Request $request, Process $process, array $raw, Schema $schema)
    {
        [$definition, $errors] = $schema->normalise($raw, Department::pluck('key')->all(), $process->key);
        if ($errors) {
            return back()->withErrors($errors);
        }
        $before = $process->currentVersion?->version;
        $version = $process->publish($definition, 'admin', $request->user());
        if ($version->version !== $before) {
            Audit::log('process.version', $process, ['from' => $before, 'to' => $version->version]);
        }

        return back()->with('status', __('admin.processes.saved', ['version' => $version->version]));
    }
}
