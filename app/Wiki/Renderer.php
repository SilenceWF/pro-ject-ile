<?php

namespace App\Wiki;

use App\Models\Project;
use App\Models\User;
use App\Models\WikiPage;
use App\Models\WikiSpace;
use Tiptap\Editor;
use Tiptap\Marks;
use Tiptap\Nodes;

/**
 * Turns a cleaned wiki document into HTML for one reader. Task codes (GRA-5) and [[Page]]
 * references become links only when that reader may open what they point to.
 */
class Renderer
{
    public const PATTERN = '/\[\[([^\[\]\n]{1,160})\]\]|\b([A-Z][A-Z0-9]{1,9})-(\d{1,6})\b/u';

    private array $cache = [];

    public function __construct(private User $viewer, private WikiSpace $space) {}

    public function html(?array $doc): string
    {
        $doc = $this->linkify(Document::clean($doc));

        return (new Editor(['extensions' => [
            new Nodes\Document, new Nodes\Paragraph, new Nodes\Text, new Nodes\Heading(['levels' => [2, 3, 4]]),
            new Nodes\Blockquote, new Nodes\BulletList, new Nodes\OrderedList, new Nodes\ListItem,
            new Nodes\TaskList, new Nodes\TaskItem, new Nodes\CodeBlock, new Nodes\HorizontalRule, new Nodes\HardBreak,
            new Nodes\Image, new Nodes\Table, new Nodes\TableRow, new Nodes\TableHeader, new Nodes\TableCell,
            new Marks\Bold, new Marks\Italic, new Marks\Underline, new Marks\Strike, new Marks\Code,
            new Marks\Link(['HTMLAttributes' => ['target' => null, 'rel' => 'noopener noreferrer']]),
        ]]))->setContent($doc)->getHTML();
    }

    /** Split text nodes around references and give the ones the reader may open a link. */
    private function linkify(array $n, bool $inCode = false): array
    {
        if (($n['type'] ?? '') === 'text') {
            return $n; // handled by the parent
        }
        $inCode = $inCode || ($n['type'] ?? '') === 'codeBlock';
        if (empty($n['content'])) {
            return $n;
        }
        $content = [];
        foreach ($n['content'] as $child) {
            if (($child['type'] ?? '') !== 'text' || $inCode || in_array('code', array_column($child['marks'] ?? [], 'type'), true)
                || in_array('link', array_column($child['marks'] ?? [], 'type'), true)) {
                $content[] = ($child['type'] ?? '') === 'text' ? $child : $this->linkify($child, $inCode);

                continue;
            }
            array_push($content, ...$this->splitText($child));
        }
        $n['content'] = $content;

        return $n;
    }

    private function splitText(array $node): array
    {
        $text = $node['text'];
        if (! preg_match_all(self::PATTERN, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            return [$node];
        }
        $marks = $node['marks'] ?? [];
        $out = [];
        $at = 0;
        $piece = function (string $t, ?string $href = null) use (&$out, $marks) {
            if ($t === '') {
                return;
            }
            $m = $href ? array_merge($marks, [['type' => 'link', 'attrs' => ['href' => $href]]]) : $marks;
            $out[] = $m ? ['type' => 'text', 'text' => $t, 'marks' => $m] : ['type' => 'text', 'text' => $t];
        };
        foreach ($matches as $m) {
            [$whole, $offset] = $m[0];
            $piece(substr($text, $at, $offset - $at));
            if (isset($m[1]) && $m[1][1] >= 0 && $m[1][0] !== '') {
                [$href, $label] = $this->page($m[1][0]);
                $piece($label, $href);
            } else {
                $piece($whole, $this->task($m[2][0], (int) $m[3][0]));
            }
            $at = $offset + strlen($whole);
        }
        $piece(substr($text, $at));

        return $out;
    }

    /** [[Title]] or [[space:Title]] → [url or null, label]. */
    private function page(string $ref): array
    {
        $page = Links::resolve($ref, $this->space);
        $label = $page?->title ?? trim(str_contains($ref, ':') ? substr($ref, strpos($ref, ':') + 1) : $ref);
        if (! $page) {
            return [null, $label];
        }
        $readable = $this->cache['space:'.$page->space_id] ??= Access::canRead($page->space, $this->viewer);

        return [$readable ? $page->url() : null, $label];
    }

    private function task(string $key, int $number): ?string
    {
        return $this->cache["task:$key-$number"] ??= (function () use ($key, $number) {
            $project = Project::where('key', $key)->with('members')->first();
            $task = $project?->tasks()->where('number', $number)->first();
            if (! $task) {
                return null;
            }
            $task->setRelation('project', $project);

            return $task->visibleTo($this->viewer) ? route('tasks.show', $task) : null;
        })() ?: null;
    }

    /** Pages this one points to (whoever reads it), for backlinks. */
    public static function referencedPages(WikiPage $page): array
    {
        $ids = [];
        $walk = function (array $n) use (&$walk, &$ids, $page) {
            foreach ((array) ($n['marks'] ?? []) as $mark) {
                if (($mark['type'] ?? '') === 'link' && preg_match('~/wiki/([a-z0-9_-]+)/([a-z0-9-]+)~', (string) ($mark['attrs']['href'] ?? ''), $m)) {
                    $space = WikiSpace::where('key', $m[1])->first();
                    $target = $space?->pages()->where('slug', $m[2])->value('id');
                    $target && $ids[] = $target;
                }
            }
            if (($n['type'] ?? '') === 'text' && preg_match_all('/\[\[([^\[\]\n]{1,160})\]\]/u', (string) $n['text'], $refs)) {
                foreach ($refs[1] as $ref) {
                    ($target = Links::resolve($ref, $page->space)) && $ids[] = $target->id;
                }
            }
            foreach ((array) ($n['content'] ?? []) as $c) {
                is_array($c) && $walk($c);
            }
        };
        $walk((array) $page->body);

        return array_values(array_unique(array_diff($ids, [$page->id])));
    }
}
