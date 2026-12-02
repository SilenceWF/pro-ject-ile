<?php

namespace App\Notifications;

use App\Models\Comment;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Str;

class Mentioned extends AppNotification
{
    public function __construct(public Comment $comment, public User $actor)
    {
        parent::__construct();
    }

    protected function kind(): string
    {
        return 'mentioned';
    }

    protected function params(): array
    {
        $on = $this->comment->commentable;

        return [
            'actor' => $this->actor->name,
            'title' => $on instanceof Task ? $on->code().' '.$on->title : ($on instanceof Project ? $on->title : ''),
        ];
    }

    protected function details(): ?string
    {
        return Str::limit($this->comment->body, 300);
    }

    protected function url(): string
    {
        $on = $this->comment->commentable;

        return $on instanceof Task ? route('tasks.show', $on).'#comments' : route('projects.show', $on);
    }
}
