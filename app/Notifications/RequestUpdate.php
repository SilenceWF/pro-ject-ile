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

    protected function mail(object $notifiable): array
    {
        $project = $this->project;
        $def = $project->definition();
        $params = $this->params();
        $toCoordinator = in_array($this->event, ['submitted', 'reply'], true);

        return [
            'label' => __('ui.mail.request.'.$this->event),
            'title' => $project->title,
            'code' => $project->key,
            'intro' => __('ui.notifications.'.$this->kind(), $params),
            'facts' => [
                $this->fact(__('ui.mail.facts.request'), $project->key, true),
                $this->fact(__('ui.mail.facts.process'), $def?->name()),
                $this->fact(__('ui.mail.facts.stage'), in_array($project->request_status, ['new', 'done', 'rejected'], true) ? null : $project->stageNames()),
                $this->fact(__('ui.mail.facts.status'), __('ui.request.statuses.'.$project->request_status)),
                $this->fact(__('ui.mail.facts.requester'), $toCoordinator ? $project->requester?->name : null),
            ],
            'button' => __('ui.mail.open_request'),
            'reason' => match (true) {
                $this->event === 'stage_opened' => __('ui.mail.reason.stage', ['stage' => $params['stage']]),
                $toCoordinator => __('ui.mail.reason.coordinator', ['process' => $def?->name() ?? '']),
                default => __('ui.mail.reason.requester'),
            },
        ];
    }

    protected function url(): string
    {
        return route('projects.show', [$this->project, 'view' => 'request']);
    }
}
