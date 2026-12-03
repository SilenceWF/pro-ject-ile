<?php

namespace App\Wiki;

use App\Models\WikiPage;
use App\Models\WikiSpace;
use Illuminate\Support\Facades\DB;

class Links
{
    /** "Title" (this space) or "space-key:Title" → the page, or null. */
    public static function resolve(string $ref, WikiSpace $here): ?WikiPage
    {
        $ref = trim($ref);
        $space = $here;
        if (preg_match('/^([a-z0-9_-]{1,40}):(.+)$/', $ref, $m) && ($other = WikiSpace::where('key', $m[1])->first())) {
            $space = $other;
            $ref = trim($m[2]);
        }

        return $space->pages()->where(fn ($q) => $q->where('title', $ref)->orWhereRaw('lower(title) = ?', [mb_strtolower($ref)])->orWhere('slug', $ref))->with('space')->first();
    }

    public static function sync(WikiPage $page): void
    {
        $ids = Renderer::referencedPages($page);
        DB::transaction(function () use ($page, $ids) {
            DB::table('wiki_links')->where('from_page_id', $page->id)->delete();
            DB::table('wiki_links')->insert(array_map(fn ($id) => ['from_page_id' => $page->id, 'to_page_id' => $id], $ids));
        });
    }
}
