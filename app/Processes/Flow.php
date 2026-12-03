<?php

namespace App\Processes;

use App\Models\Department;
use App\Models\Project;
use App\Models\ProjectStage;
use App\Models\User;
use App\Notifications\RequestUpdate;
use App\Services\Audit;
use App\Services\History;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Runs a request through its stages: several can be open at once, a stage can be skipped by the
 * answers, wait for parallel branches (join), require a decision or finished tasks (gate) and send
 * the request to a different stage depending on the decision (routes).
 *
 * The open stages are the rows of project_stages with no left_at; projects.stage_key keeps the
 * "main" one (the first open stage in definition order) for lists, exports and notifications.
 */
class Flow
{
    private const MAX_DEPTH = 50;

    /** Open stage rows, in definition order. */
    public function open(Project $project): Collection
    {
        $def = $project->definition();
        $order = array_flip(array_column($def->stages(), 'key'));

        return ProjectStage::where('project_id', $project->id)->whereNull('left_at')->get()
            ->sortBy(fn (ProjectStage $r) => $order[$r->stage_key] ?? 999)->values();
    }

    /** What still blocks completing an open stage (empty = nothing). */
    public function gate(Project $project, ProjectStage $row): array
    {
        $def = $project->definition();
        $requires = $def->stage($row->stage_key)['requires'] ?? [];
        $missing = [];
        if (! empty($requires['decision']) && ! $row->decision) {
            $missing[] = __('ui.flow.needs_decision');
        }
        foreach ($requires['tasks_done'] ?? [] as $deptKey) {
            $open = $project->tasks()->open()->whereHas('department', fn ($d) => $d->where('key', $deptKey))->count();
            if ($open) {
                $dept = Department::where('key', $deptKey)->first();
                $missing[] = trans_choice('ui.flow.needs_tasks', $open, ['n' => $open, 'department' => $dept?->label() ?? $deptKey]);
            }
        }

        return $missing;
    }

    /** Where completing an open stage would lead now (for the button label). */
    public function destinations(Project $project, ProjectStage $row): array
    {
        $def = $project->definition();
        $out = [];
        foreach ($def->successors($row->stage_key, $row->decision) as $target) {
            array_push($out, ...$this->resolve($def, (array) $project->request_data, $target));
        }

        return array_values(array_unique($out));
    }

    /**
     * Complete an open stage and open what follows. With a gate that does not pass, a reason
     * ($override) is required; the override is written to the history and the audit log.
     *
     * @return string 'continue' | 'end' | 'close'
     */
    public function complete(Project $project, string $stageKey, User $actor, ?string $override = null): string
    {
        $def = $project->definition();
        $row = ProjectStage::where('project_id', $project->id)->where('stage_key', $stageKey)->whereNull('left_at')->latest('id')->first();
        if (! $row) {
            throw ValidationException::withMessages(['stage' => __('ui.flow.not_open')]);
        }
        $missing = $this->gate($project, $row);
        $override = $override !== null ? trim($override) : null;
        if ($missing && ! $override) {
            throw ValidationException::withMessages(['gate' => implode(' ', $missing)]);
        }

        $result = DB::transaction(function () use ($project, $def, $row, $missing, $override, $actor) {
            $row->update(['left_at' => now(), 'outcome' => $missing ? 'override' : 'completed', 'note' => $missing ? mb_substr((string) $override, 0, 500) : null]);
            $terminal = null;
            foreach ($def->successors($row->stage_key, $row->decision) as $target) {
                $terminal = $this->enter($project, $def, $target, $actor, 0) ?? $terminal;
            }
            $this->syncMain($project);

            return $terminal;
        });

        $name = loc($def->stage($stageKey)['name'] ?? $stageKey);
        if ($missing) {
            History::record($project, 'request.gate_override', ['stage' => $name, 'reason' => mb_substr((string) $override, 0, 200)], null, $actor);
            Audit::log('request.gate_override', $project, ['stage' => $stageKey, 'missing' => $missing, 'reason' => $override], $actor);
        } else {
            History::record($project, 'request.stage_done', ['stage' => $name], null, $actor);
        }

        if ($this->open($project)->isNotEmpty()) {
            return 'continue';
        }

        return $result === 'close' ? 'close' : 'end';
    }

    /** Coordinator's manual move: close every open stage and open this one (no conditions). */
    public function jump(Project $project, string $stageKey, User $actor, ?string $note = null): void
    {
        $def = $project->definition();
        abort_unless($def->stage($stageKey), 422);
        DB::transaction(function () use ($project, $stageKey, $actor, $note) {
            ProjectStage::where('project_id', $project->id)->whereNull('left_at')
                ->update(['left_at' => now(), 'outcome' => 'jump', 'note' => $note ? mb_substr($note, 0, 500) : null]);
            $this->openStage($project, $stageKey, $actor, notifyOwners: true);
            $this->syncMain($project);
        });
    }

    /** Close every open stage (the request is closed). */
    public function closeAll(Project $project): void
    {
        ProjectStage::where('project_id', $project->id)->whereNull('left_at')->update(['left_at' => now(), 'outcome' => 'closed']);
    }

    /** Remember a decision on the open stage that asks for one (or routes by it). */
    public function recordDecision(Project $project, string $decision): void
    {
        $def = $project->definition();
        $open = $this->open($project);
        $row = $open->first(fn ($r) => ! empty($def->stage($r->stage_key)['routes']) || ! empty($def->stage($r->stage_key)['requires']['decision']))
            ?? $open->firstWhere('stage_key', $project->stage_key) ?? $open->first();
        $row?->update(['decision' => $decision]);
    }

    /** No stage open any more while the request still runs: the coordinator can close it. */
    public function readyToClose(Project $project): bool
    {
        return in_array($project->request_status, ['active', 'info'], true) && $this->open($project)->isEmpty()
            && ProjectStage::where('project_id', $project->id)->exists();
    }

    // ── Internals ─────────────────────────────────────────────────────────

    /** Enter a target: open it, skip it (and go on) or wait for other branches. Returns a terminal if reached. */
    private function enter(Project $project, Definition $def, string $target, User $actor, int $depth): ?string
    {
        if (in_array($target, Definition::TERMINALS, true)) {
            return $target;
        }
        if ($depth > self::MAX_DEPTH || ! $def->stage($target)) {
            return null;
        }
        if (! $def->stageApplies($target, (array) $project->request_data)) {
            ProjectStage::create(['project_id' => $project->id, 'stage_key' => $target, 'user_id' => $actor->id,
                'entered_at' => now(), 'left_at' => now(), 'skipped' => true, 'outcome' => 'skipped']);
            $terminal = null;
            foreach ($def->defaultNext($target) as $next) {
                $terminal = $this->enter($project, $def, $next, $actor, $depth + 1) ?? $terminal;
            }

            return $terminal;
        }
        $open = $this->open($project);
        if ($open->contains('stage_key', $target)) {
            return null; // two branches meet at a stage that is already open
        }
        if (! empty($def->stage($target)['join']) && $open->contains(fn ($r) => $def->canReach($r->stage_key, $target))) {
            return null; // another branch will arrive here later
        }
        $this->openStage($project, $target, $actor, notifyOwners: true);

        return null;
    }

    private function openStage(Project $project, string $key, User $actor, bool $notifyOwners): void
    {
        ProjectStage::create(['project_id' => $project->id, 'stage_key' => $key, 'user_id' => $actor->id, 'entered_at' => now()]);
        History::record($project, 'request.stage', ['to' => loc($project->definition()->stage($key)['name'])], null, $actor);
        if ($notifyOwners) {
            $this->notifyOwners($project, $key, $actor);
        }
    }

    /** The members of the stage's owner departments who are in the team hear that it started. */
    private function notifyOwners(Project $project, string $key, User $actor): void
    {
        $owners = array_diff($project->definition()->stage($key)['owners'] ?? [], ['coordinator']);
        if (! $owners) {
            return;
        }
        $team = $project->members()->where('member_type', 'department')->pluck('member_id')->all();
        $users = User::where('is_active', true)->whereKeyNot($actor->id)
            ->whereHas('departments', fn ($d) => $d->whereIn('departments.id', $team ?: [0])->whereIn('key', $owners))->get();
        $stage = loc($project->definition()->stage($key)['name']);
        Notification::send($users, new RequestUpdate($project, 'stage_opened', $actor, ['stage' => $stage]));
    }

    /** Skipped stages are passed through: where would a target really land? */
    private function resolve(Definition $def, array $data, string $target, int $depth = 0): array
    {
        if (in_array($target, Definition::TERMINALS, true) || $depth > self::MAX_DEPTH || $def->stageApplies($target, $data)) {
            return [$target];
        }
        $out = [];
        foreach ($def->defaultNext($target) as $next) {
            array_push($out, ...$this->resolve($def, $data, $next, $depth + 1));
        }

        return $out;
    }

    private function syncMain(Project $project): void
    {
        $first = $this->open($project)->first();
        if ($first && $first->stage_key !== $project->stage_key) {
            $project->update(['stage_key' => $first->stage_key]);
        }
    }
}
