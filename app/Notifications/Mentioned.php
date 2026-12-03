<?php

namespace App\Notifications;

use App\Models\Comment;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Models\WikiPage;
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
            'title' => match (true) {
                $on instanceof Task => $on->code().' '.$on->title,
                $on instanceof Project, $on instanceof WikiPage => $on->title,
                default => '',
            },
        ];
    }

    protected function details(): ?string
    {
        return Str::limit($this->comment->body, 300);
    }

    protected function mail(object $notifiable): array
    {
        $on = $this->comment->commentable;

        return [
            'label' => __('ui.mail.mentioned'),
            'title' => $on instanceof Task ? $on->title : (string) ($this->params()['title'] ?: __('ui.mail.mentioned')),
            'code' => $on instanceof Task ? $on->code() : null,
            'intro' => __('ui.mail.mentioned_intro', ['actor' => $this->actor->name]),
            'facts' => $on instanceof Task ? [$this->projectFact($on->project)] : ($on instanceof Project ? [$this->projectFact($on)] : []),
            'button' => __('ui.mail.open_comment'),
            'reason' => __('ui.mail.reason.mentioned'),
        ];
    }

    protected function url(): string
    {
        $on = $this->comment->commentable;

        return match (true) {
            $on instanceof Task => route('tasks.show', $on).'#comments',
            $on instanceof WikiPage => $on->url().'#comments',
            default => route('projects.show', $on),
        };
    }
}
