<?php

namespace App\Wiki;

use App\Models\User;
use App\Models\WikiSpace;
use Illuminate\Support\Collection;

/**
 * Who may read and write a wiki space. Project spaces follow the project (requests have no wiki,
 * because their departments see only their own work); company spaces have their own members.
 */
class Access
{
    public static function canRead(WikiSpace $space, User $user): bool
    {
        if ($user->seesEverything()) {
            return true;
        }
        if ($space->project_id) {
            $project = $space->project;

            return $project && ! $project->isRequest() && in_array($project->loadMissing('members')->roleFor($user), ['lead', 'editor', 'viewer'], true);
        }

        return $space->visibility === 'company' || self::role($space, $user) !== null;
    }

    public static function canWrite(WikiSpace $space, User $user): bool
    {
        if ($user->hasRole('auditor')) {
            return false;
        }
        if ($space->project_id) {
            $project = $space->project;

            return $project && ! $project->isRequest() && ! $project->isArchived() && $project->loadMissing('members')->canEdit($user);
        }

        return $user->isAdmin() || self::role($space, $user) === 'editor';
    }

    /** Settings and members of a space: admins (and project leads for their project's space). */
    public static function canManage(WikiSpace $space, User $user): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $space->project_id !== null && $space->project?->loadMissing('members')->canManage($user);
    }

    /** The user's role among the space members: editor, reader or null. Editor wins. */
    public static function role(WikiSpace $space, User $user): ?string
    {
        $departments = $user->departmentIds();
        $roles = $space->loadMissing('members')->members
            ->filter(fn ($m) => ($m->member_type === 'user' && $m->member_id === $user->id)
                || ($m->member_type === 'department' && in_array($m->member_id, $departments, true)))
            ->pluck('role');

        return $roles->contains('editor') ? 'editor' : ($roles->isNotEmpty() ? 'reader' : null);
    }

    /** Every space the user may read. */
    public static function readable(User $user): Collection
    {
        return WikiSpace::with(['project.members', 'members'])->orderBy('sort_order')->orderBy('id')->get()
            ->filter(fn (WikiSpace $s) => self::canRead($s, $user))->values();
    }
}
