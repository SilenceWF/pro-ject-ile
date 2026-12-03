<?php

namespace App\Notifications;

use App\Models\Task;
use App\Models\User;

class TaskAssigned extends AppNotification
{
    public function __construct(public Task $task, public User $actor, bool $viaMail = true)
    {
        parent::__construct($viaMail);
    }

    protected function kind(): string
    {
        return $this->task->assignee_id ? 'task_assigned' : 'task_assigned_department';
    }

    protected function params(): array
    {
        return [
            'actor' => $this->actor->name,
            'code' => $this->task->code(),
            'title' => $this->task->title,
            'project' => $this->task->project->title,
            'department' => $this->task->department?->label() ?? '',
            'due' => $this->task->due_date ? local_date($this->task->due_date) : '—',
        ];
    }

    protected function mail(object $notifiable): array
    {
        $task = $this->task;
        $department = $task->department?->label();
        $forDepartment = ! $task->assignee_id && $department;

        return [
            'label' => __('ui.mail.task_new'),
            'eyebrow' => $forDepartment ? __('ui.mail.task_new').' · '.$department : __('ui.mail.task_new'),
            'title' => $task->title,
            'code' => $task->code(),
            'intro' => $forDepartment
                ? __('ui.mail.task_new_department_intro', ['actor' => $this->actor->name, 'department' => $department])
                : __('ui.mail.task_new_intro', ['actor' => $this->actor->name]),
            'facts' => $this->taskFacts($task),
            'button' => __('ui.mail.open_task'),
            'reason' => match (true) {
                ! $forDepartment => __('ui.mail.reason.assigned'),
                $notifiable instanceof User => __('ui.mail.reason.department', ['department' => $department]),
                default => __('ui.mail.reason.department_mailbox', ['department' => $department]),
            },
        ];
    }

    protected function url(): string
    {
        return route('tasks.show', $this->task);
    }
}
