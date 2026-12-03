<?php

namespace App\Wiki;

use App\Models\User;
use App\Models\WikiPage;
use App\Models\WikiRevision;
use App\Models\WikiSpace;
use App\Services\Audit;
use App\Services\History;
use App\Support\Slug;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Creating, saving, moving and deleting wiki pages. Every save is a new revision. */
class Pages
{
    public function create(WikiSpace $space, string $title, ?array $body, User $user, ?WikiPage $parent = null): WikiPage
    {
        return DB::transaction(function () use ($space, $title, $body, $user, $parent) {
            $page = $space->pages()->create([
                'title' => $title, 'slug' => $this->slug($space, $title), 'parent_id' => $parent?->id,
                'position' => (float) $space->pages()->where('parent_id', $parent?->id)->max('position') + 1,
                'created_by' => $user->id,
            ]);
            $this->write($page, $title, $body, null, $user);

            return $page;
        });
    }

    /**
     * Save a new version. $base is the revision the editor started from; if someone saved in
     * between, nothing is written and null comes back.
     */
    public function save(WikiPage $page, string $title, ?array $body, ?string $summary, User $user, int $base): ?WikiRevision
    {
        return DB::transaction(function () use ($page, $title, $body, $summary, $user, $base) {
            $fresh = WikiPage::lockForUpdate()->findOrFail($page->id);
            if ($fresh->revision !== $base) {
                return null;
            }

            return $this->write($fresh, $title, $body, $summary, $user);
        });
    }

    /** Bring back an old version as a new one (nothing is lost). */
    public function restore(WikiPage $page, WikiRevision $old, User $user): WikiRevision
    {
        return DB::transaction(fn () => $this->write(WikiPage::lockForUpdate()->findOrFail($page->id), $old->title, $old->body, __('wiki.restored_from', ['n' => $old->number]), $user));
    }

    private function write(WikiPage $page, string $title, ?array $body, ?string $summary, User $user): WikiRevision
    {
        $body = Document::clean($body);
        $text = Document::text($body);
        $number = $page->revision + 1;
        $page->forceFill(['title' => $title, 'body' => $body, 'body_text' => $text, 'search_text' => Document::fold($title."\n".$text), 'revision' => $number, 'updated_by' => $user->id])->save();
        $revision = WikiRevision::create([
            'page_id' => $page->id, 'number' => $number, 'title' => $title, 'body' => $body, 'body_text' => $text,
            'user_id' => $user->id, 'summary' => $summary ? Str::limit($summary, 250, '') : null, 'created_at' => now(),
        ]);
        Links::sync($page->setRelation('space', $page->space));
        if ($project = $page->space->project) {
            History::record($project, $number === 1 ? 'wiki.page_created' : 'wiki.page_updated', ['title' => $title], null, $user);
        }

        return $revision;
    }

    /** Move in the tree: new parent and place among its children. Refuses cycles. */
    public function move(WikiPage $page, ?WikiPage $parent, ?int $before = null): bool
    {
        for ($p = $parent; $p; $p = $p->parent) {
            if ($p->id === $page->id) {
                return false;
            }
        }
        $siblings = $page->space->pages()->where('parent_id', $parent?->id)->whereKeyNot($page->id)->orderBy('position')->pluck('id')->all();
        $index = $before !== null ? array_search($before, $siblings, true) : false;
        array_splice($siblings, $index === false ? count($siblings) : $index, 0, [$page->id]);
        DB::transaction(function () use ($siblings, $parent, $page) {
            foreach ($siblings as $i => $id) {
                WikiPage::whereKey($id)->update(['position' => $i + 1] + ($id === $page->id ? ['parent_id' => $parent?->id] : []));
            }
        });

        return true;
    }

    public function trash(WikiPage $page, User $user): bool
    {
        if ($page->children()->exists()) {
            return false;
        }
        $page->delete();
        Audit::log('wiki.page_trashed', $page, ['title' => $page->title, 'space' => $page->space->key], $user);

        return true;
    }

    public function untrash(WikiPage $page, User $user): void
    {
        if ($page->parent_id && ! WikiPage::whereKey($page->parent_id)->exists()) {
            $page->parent_id = null;
        }
        $page->restore();
        Audit::log('wiki.page_restored', $page, ['title' => $page->title], $user);
    }

    public function purge(WikiPage $page, User $user): void
    {
        Audit::log('wiki.page_purged', $page, ['title' => $page->title, 'space' => $page->space->key, 'revisions' => $page->revision], $user);
        $page->files()->get()->each->delete();
        $page->forceDelete();
    }

    private function slug(WikiSpace $space, string $title): string
    {
        $base = Slug::make($title) ?: 'page';
        $slug = $base;
        for ($n = 2; WikiPage::withTrashed()->where('space_id', $space->id)->where('slug', $slug)->exists(); $n++) {
            $slug = $base.'-'.$n;
        }

        return $slug;
    }
}
