<?php

namespace App\Notifications;

use App\Models\Task;
use App\Models\User;

class TaskStatusChanged extends AppNotification
{
    public function __construct(public Task $task, public User $actor)
    {
        parent::__construct();
    }

    protected function kind(): string
    {
        return $this->task->status->category === 'blocked' ? 'task_blocked' : 'task_done';
    }

    protected function params(): array
    {
        return ['actor' => $this->actor->name, 'code' => $this->task->code(), 'title' => $this->task->title, 'project' => $this->task->project->title];
    }

    protected function url(): string
    {
        return route('tasks.show', $this->task);
    }
}
