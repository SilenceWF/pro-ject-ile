<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A wiki space: the wiki of one project, or a company space with its own members. */
class WikiSpace extends Model
{
    public const VISIBILITIES = ['company', 'members'];

    protected $guarded = ['id'];

    protected $casts = ['name' => 'array'];

    public function getRouteKeyName(): string
    {
        return 'key';
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function members(): HasMany
    {
        return $this->hasMany(WikiSpaceMember::class, 'space_id');
    }

    public function pages(): HasMany
    {
        return $this->hasMany(WikiPage::class, 'space_id');
    }

    public function files(): HasMany
    {
        return $this->hasMany(WikiFile::class, 'space_id');
    }

    public function isProjectSpace(): bool
    {
        return $this->project_id !== null;
    }

    public function label(): string
    {
        return $this->project_id ? (string) $this->project?->title : loc($this->name);
    }

    /** The space of a project, created the first time someone opens it. */
    public static function forProject(Project $project): self
    {
        return self::firstOrCreate(['project_id' => $project->id], [
            'key' => strtolower($project->key).'-'.$project->id,
            'name' => ['el' => $project->title],
            'color' => $project->color ?: '#64748B',
            'visibility' => 'members',
        ]);
    }
}
