<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;

/**
 * Records what happened in a project. Every entry appears in the project's history; actions
 * that matter as evidence (membership, permissions, deletions, decisions) also go to the
 * hash-chained audit log.
 */
class History
{
    private const AUDITED = [
        'project.created', 'project.updated', 'project.archived', 'project.restored', 'project.deleted',
        'member.added', 'member.changed', 'member.removed',
        'task.deleted', 'attachment.added', 'attachment.deleted', 'status.changed_set',
        'request.submitted', 'request.team', 'request.stage', 'request.decision', 'request.status', 'request.info', 'request.reply',
    ];

    public static function record(Project $project, string $action, array $data = [], ?Task $task = null, ?User $actor = null): Activity
    {
        $actor ??= auth()->user();

        $activity = Activity::create([
            'project_id' => $project->id,
            'task_id' => $task?->id,
            'user_id' => $actor?->id,
            'action' => $action,
            'data' => $data ?: null,
            'created_at' => now(),
        ]);

        if (in_array($action, self::AUDITED, true)) {
            Audit::log($action, $task ?? $project, array_filter([
                'project' => $project->key,
                'task' => $task ? $project->key.'-'.$task->number : null,
            ]) + $data, $actor);
        }

        return $activity;
    }
}
