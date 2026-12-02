<?php

namespace App\Console\Commands;

use App\Mail\DailyDigest;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Services\Audit;
use App\Support\MailStatus;
use App\Support\Settings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Morning summary for project leads: overdue and blocked tasks, and projects whose next action
 * is missing or past due. Runs from the scheduler every minute and sends once a day, at the
 * time set in Admin → Settings.
 */
class DigestSend extends Command
{
    protected $signature = 'digest:send {--force : Send now, whatever the time and even if already sent today}';

    protected $description = 'Email the morning summary to project leads';

    public function handle(Settings $settings, MailStatus $mail): int
    {
        $tz = setting('timezone', 'Europe/Athens');
        $now = now($tz);
        $force = (bool) $this->option('force');

        if (! $force) {
            if (! $settings->get('digest.enabled', true) || $now->isWeekend()) {
                return self::SUCCESS;
            }
            if ($now->format('H:i') < (string) $settings->get('digest.time', '08:30') || $settings->get('digest_last_sent') === $now->toDateString()) {
                return self::SUCCESS;
            }
        }
        if (! $mail->canSend()) {
            $this->warn('Email sending is not switched on (Admin → Settings). Nothing sent.');

            return self::SUCCESS;
        }
        $settings->set('digest_last_sent', $now->toDateString());

        $sent = 0;
        foreach ($this->leads() as $user) {
            $digest = $this->digestFor($user);
            if (! $digest['count']) {
                continue;
            }
            try {
                Mail::to($user->email)->send(new DailyDigest($user, $digest));
                $sent++;
            } catch (Throwable $e) {
                report($e);
                $this->error($user->email.': '.$e->getMessage());
            }
        }
        Audit::log('digest.sent', null, ['recipients' => $sent, 'date' => $now->toDateString()]);
        $this->info("Summary sent to $sent people.");

        return self::SUCCESS;
    }

    /** People who own or lead at least one active project. */
    private function leads()
    {
        $ownerIds = Project::active()->whereIn('status', ['planned', 'active', 'on_hold'])->pluck('owner_id');
        $leadIds = Project::active()->whereIn('status', ['planned', 'active', 'on_hold'])
            ->join('project_members', 'project_members.project_id', '=', 'projects.id')
            ->where('project_members.member_type', 'user')->where('project_members.role', 'lead')
            ->pluck('project_members.member_id');

        $coordinatorIds = DB::table('process_coordinators')->join('processes', 'processes.id', '=', 'process_coordinators.process_id')
            ->where('processes.is_active', true)->pluck('process_coordinators.user_id');

        return User::whereIn('id', $ownerIds->merge($leadIds)->merge($coordinatorIds)->filter()->unique()->all() ?: [0])
            ->where('is_active', true)->whereNotNull('email')->get();
    }

    public function digestFor(User $user): array
    {
        $versions = DB::table('process_versions')->join('process_coordinators', 'process_coordinators.process_id', '=', 'process_versions.process_id')
            ->where('process_coordinators.user_id', $user->id)->pluck('process_versions.id')->all();
        $projects = Project::active()->whereIn('status', ['planned', 'active', 'on_hold'])
            ->where(fn ($q) => $q->where('owner_id', $user->id)->orWhereIn('process_version_id', $versions ?: [0])->orWhereHas('members', fn ($m) => $m
                ->where('member_type', 'user')->where('member_id', $user->id)->where('role', 'lead')))
            ->get();
        $newRequests = $projects->where('request_status', 'new')->values();
        $projects = $projects->reject(fn (Project $p) => $p->request_status === 'new');
        $ids = $projects->pluck('id')->all() ?: [0];
        $with = ['project', 'assignee', 'department', 'status'];

        $overdue = Task::overdue()->whereIn('project_id', $ids)->with($with)->orderBy('due_date')->get();
        $blocked = Task::whereIn('project_id', $ids)->whereHas('status', fn ($s) => $s->where('category', 'blocked'))->with($with)->get();
        $noNext = $projects->filter(fn (Project $p) => ! $p->next_action || ($p->next_action_due && $p->next_action_due->lt(today_local())))->values();

        return [
            'new_requests' => $newRequests, 'overdue' => $overdue, 'blocked' => $blocked, 'no_next' => $noNext,
            'count' => $newRequests->count() + $overdue->count() + $blocked->count() + $noNext->count(),
        ];
    }
}
