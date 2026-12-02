<?php

namespace App\Notifications;

use App\Models\Project;
use App\Models\User;

/** Something happened to a request: submitted, team formed, stage, status, decision, question, reply. */
class RequestUpdate extends AppNotification
{
    public function __construct(public Project $project, public string $event, public ?User $actor = null, public array $extra = [], public ?string $text = null)
    {
        parent::__construct();
    }

    protected function kind(): string
    {
        return 'request_'.$this->event;
    }

    protected function params(): array
    {
        $def = $this->project->definition();

        return array_merge([
            'code' => $this->project->key,
            'title' => $this->project->title,
            'process' => $def?->name() ?? '',
            'actor' => $this->actor?->name ?? '',
            'stage' => $def ? loc($def->stage($this->project->stage_key)['name'] ?? null) : '',
            'status' => __('ui.request.statuses.'.$this->project->request_status),
        ], $this->extra);
    }

    protected function details(): ?string
    {
        return $this->text;
    }

    protected function url(): string
    {
        return route('projects.show', [$this->project, 'view' => 'request']);
    }
}
