<?php

namespace App\Services;

use App\Models\Department;
use App\Models\Process;
use App\Models\Project;
use App\Models\ProjectStage;
use App\Models\User;
use App\Notifications\RequestUpdate;
use App\Processes\Definition;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The life of a request: submitted → team formed (active) → stages, decision → done or rejected,
 * with "waiting for information" in between. Every step is in the history and the audit log,
 * and the requester is kept informed.
 */
class Requests
{
    public function __construct(private Tasks $tasks) {}

    /**
     * Check the answers on the server: required fields, conditions, types and options.
     * Only fields that apply are kept.
     *
     * @throws ValidationException
     */
    public function clean(Definition $def, array $input): array
    {
        $data = [];
        $errors = [];
        foreach ($def->fields() as $key => $f) {
            if (! $def->applies($f, $data)) {
                continue;
            }
            $value = $input[$key] ?? null;
            if (is_string($value)) {
                $value = trim($value);
            }
            if ($f['type'] === 'multi') {
                $value = array_values(array_filter(array_map('strval', (array) ($value ?? [])), fn ($v) => $v !== ''));
            }
            $empty = $value === null || $value === '' || $value === [];
            if ($empty) {
                if ($f['required']) {
                    $errors["data.$key"] = __('ui.request.required', ['field' => loc($f['label'])]);
                }

                continue;
            }
            $allowed = array_column($f['options'], 'value');
            $ok = match ($f['type']) {
                'number' => is_numeric(str_replace(',', '.', (string) $value)),
                'date' => is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && strtotime($value) !== false,
                'choice' => in_array((string) $value, $allowed, true),
                'multi' => ! array_diff($value, $allowed),
                default => is_string($value) && mb_strlen($value) <= ($f['type'] === 'textarea' ? 10000 : 255),
            };
            if (! $ok) {
                $errors["data.$key"] = __('ui.request.invalid', ['field' => loc($f['label'])]);

                continue;
            }
            $data[$key] = $f['type'] === 'number' ? str_replace(',', '.', (string) $value) : $value;
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $data;
    }

    /** @param UploadedFile[] $files */
    public function submit(Process $process, array $input, array $files, User $requester): Project
    {
        $def = $process->definition();
        $data = $this->clean($def, $input);

        $project = DB::transaction(function () use ($process, $def, $data, $requester) {
            $project = Project::create([
                'key' => $process->nextNumber(),
                'title' => Str::limit((string) $data[$def->titleField()], 155, '…'),
                'color' => $def->color(),
                'visibility' => 'members',
                'status' => 'planned',
                'created_by' => $requester->id,
                'process_version_id' => $process->current_version_id,
                'requester_id' => $requester->id,
                'request_status' => 'new',
                'stage_key' => $def->firstStage(),
                'request_data' => $data,
            ]);
            ProjectStage::create(['project_id' => $project->id, 'stage_key' => $def->firstStage(), 'user_id' => $requester->id, 'entered_at' => now()]);

            return $project;
        });

        foreach ($files as $file) {
            $project->attachments()->create([
                'project_id' => $project->id, 'user_id' => $requester->id,
                'path' => $file->store('attachments/'.$project->id, 'local'),
                'original_name' => Str::limit($file->getClientOriginalName(), 250, ''),
                'mime' => $file->getMimeType(), 'size' => $file->getSize(),
            ]);
        }

        History::record($project, 'request.submitted', ['code' => $project->key, 'process' => $def->name()], null, $requester);
        $requester->notify(new RequestUpdate($project, 'received', $requester));
        Notification::send($process->coordinators()->where('is_active', true)->get(), new RequestUpdate($project, 'submitted', $requester));

        return $project;
    }

    /**
     * Form the team (or add to it later): each department joins as editor and gets its default
     * tasks, once, optionally assigned to a person. The first time, the request becomes active.
     *
     * @param  array<string, int|null>  $team  department key => responsible user id (or null)
     */
    public function formTeam(Project $project, array $team, User $actor): array
    {
        $def = $project->definition();
        $added = [];
        DB::transaction(function () use ($project, $def, $team, $actor, &$added) {
            foreach ($team as $key => $assignee) {
                $config = $def->department($key);
                $department = Department::where('key', $key)->first();
                if (! $config || ! $department) {
                    continue;
                }
                $member = $project->members()->firstOrCreate(['member_type' => 'department', 'member_id' => $department->id], ['role' => 'editor']);
                if ($member->wasRecentlyCreated) {
                    $added[] = $department->label();
                }
                $assignee = $assignee && $department->users()->whereKey($assignee)->exists() ? (int) $assignee : null;
                foreach ($config['tasks'] as $i => $title) {
                    $sourceKey = 'proc:'.$key.':'.$i;
                    if ($project->tasks()->where('source_key', $sourceKey)->exists()) {
                        continue; // never twice (ΛΑ-08)
                    }
                    $this->tasks->create($project, [
                        'title' => loc($title), 'department_id' => $department->id, 'assignee_id' => $assignee,
                        'due_date' => today_local()->addDays($def->dueDays())->toDateString(), 'source_key' => $sourceKey,
                    ], $actor);
                }
            }
            $project->load('members');
        });

        if ($added) {
            History::record($project, 'request.team', ['departments' => implode(', ', $added)], null, $actor);
        }
        if ($project->request_status === 'new') {
            $project->update(['request_status' => 'active', 'status' => 'active', 'start_date' => $project->start_date ?? today_local()]);
            if ($project->stage_key === $def->firstStage()) {
                $this->setStage($project, $def->nextStage($project->stage_key) ?? $project->stage_key, $actor, notify: false);
            }
            History::record($project, 'request.status', ['to' => __('ui.request.statuses.active')], null, $actor);
            $this->tellRequester($project, 'status', $actor);
        }

        return $added;
    }

    public function setStage(Project $project, string $stageKey, User $actor, bool $notify = true): void
    {
        $def = $project->definition();
        abort_unless($def->stage($stageKey), 422);
        if ($project->stage_key === $stageKey) {
            return;
        }
        DB::transaction(function () use ($project, $stageKey, $actor) {
            ProjectStage::where('project_id', $project->id)->whereNull('left_at')->update(['left_at' => now()]);
            ProjectStage::create(['project_id' => $project->id, 'stage_key' => $stageKey, 'user_id' => $actor->id, 'entered_at' => now()]);
            $project->update(['stage_key' => $stageKey]);
        });
        History::record($project, 'request.stage', ['to' => loc($def->stage($stageKey)['name'])], null, $actor);
        if ($notify) {
            $this->tellRequester($project, 'stage', $actor);
        }
    }

    public function decide(Project $project, string $decision, ?string $note, User $actor): void
    {
        $def = $project->definition();
        $d = $def->decision($decision);
        abort_unless($d, 422);
        $project->update(['decision' => $decision, 'decision_note' => $note]);
        History::record($project, 'request.decision', ['decision' => loc($d['label']), 'note' => (string) $note], null, $actor);
        if ($d['rejects']) {
            $this->close($project, 'rejected', $actor, $note);
        } else {
            $this->tellRequester($project, 'decision', $actor, ['decision' => loc($d['label'])], $note);
        }
    }

    public function askInfo(Project $project, string $question, User $actor): void
    {
        $project->update(['request_status' => 'info', 'info_request' => $question]);
        History::record($project, 'request.info', ['question' => Str::limit($question, 200)], null, $actor);
        $this->tellRequester($project, 'info', $actor, [], $question);
    }

    /** The requester answers: back to work (or to the coordinator's inbox if no team yet). */
    public function reply(Project $project, string $answer, User $requester): void
    {
        $project->comments()->create(['user_id' => $requester->id, 'body' => $answer]);
        $hasTeam = $project->members()->where('member_type', 'department')->exists();
        $project->update(['request_status' => $hasTeam ? 'active' : 'new', 'info_request' => null]);
        History::record($project, 'request.reply', ['answer' => Str::limit($answer, 200)], null, $requester);
        Notification::send($this->coordinators($project), new RequestUpdate($project, 'reply', $requester, [], $answer));
    }

    /** Done (into the design record) or rejected (into the rejected record). Read-only afterwards. */
    public function close(Project $project, string $status, User $actor, ?string $note = null): void
    {
        abort_unless(in_array($status, ['done', 'rejected'], true), 422);
        $def = $project->definition();
        if ($status === 'done' && $project->stage_key !== $def->lastStage()) {
            $this->setStage($project, $def->lastStage(), $actor, notify: false);
        }
        ProjectStage::where('project_id', $project->id)->whereNull('left_at')->update(['left_at' => now()]);
        $project->update([
            'request_status' => $status,
            'status' => $status === 'done' ? 'done' : 'cancelled',
            'decision' => $status === 'rejected' ? ($project->decision ?: 'rejected') : $project->decision,
            'decision_note' => $note ?? $project->decision_note,
            'info_request' => null,
            'archived_at' => now(),
        ]);
        History::record($project, 'request.status', ['to' => __('ui.request.statuses.'.$status)], null, $actor);
        $this->tellRequester($project, 'status', $actor, [], $note);
    }

    public function coordinators(Project $project)
    {
        return $project->process()?->coordinators()->where('is_active', true)->get() ?? collect();
    }

    private function tellRequester(Project $project, string $event, User $actor, array $extra = [], ?string $text = null): void
    {
        $requester = $project->requester;
        if ($requester && $requester->is_active && $requester->id !== $actor->id) {
            $requester->notify(new RequestUpdate($project->fresh(), $event, $actor, $extra, $text));
        }
    }
}
