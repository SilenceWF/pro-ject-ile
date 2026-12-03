<?php

namespace App\Wiki;

/**
 * The editor's document (ProseMirror JSON), reduced to the nodes, marks and attributes the wiki
 * allows. Anything else is dropped, so no HTML, script or outside image ever gets in.
 */
class Document
{
    private const NODES = [
        'doc' => [], 'paragraph' => [], 'text' => [], 'heading' => ['level'], 'blockquote' => [],
        'bulletList' => [], 'orderedList' => ['start'], 'listItem' => [], 'taskList' => [], 'taskItem' => ['checked'],
        'codeBlock' => ['language'], 'horizontalRule' => [], 'hardBreak' => [], 'image' => ['src', 'alt', 'title'],
        'table' => [], 'tableRow' => [], 'tableHeader' => ['colspan', 'rowspan'], 'tableCell' => ['colspan', 'rowspan'],
    ];

    private const MARKS = ['bold', 'italic', 'underline', 'strike', 'code', 'link'];

    private const MAX_NODES = 20000;

    private int $count = 0;

    public static function empty(): array
    {
        return ['type' => 'doc', 'content' => [['type' => 'paragraph']]];
    }

    public static function clean(mixed $doc): array
    {
        $self = new self;
        $out = is_array($doc) && ($doc['type'] ?? null) === 'doc' ? $self->node($doc, 0) : null;

        return $out && ! empty($out['content']) ? $out : self::empty();
    }

    /** Allowed link targets: the web, email, or a path inside the app. */
    public static function safeHref(mixed $href): ?string
    {
        $href = trim((string) $href);
        if ($href === '' || strlen($href) > 2000 || preg_match('/[\x00-\x1F\x7F]/', $href)) {
            return null;
        }

        return preg_match('~^(https?://[^\s]+|mailto:[^\s]+|/(?!/)[^\s]*)$~i', $href) ? $href : null;
    }

    /** Images only from the wiki's own files. */
    public static function safeImage(mixed $src): ?string
    {
        return preg_match('~^/wiki/files/(\d+)$~', (string) $src) ? (string) $src : null;
    }

    private function node(array $n, int $depth): ?array
    {
        $type = $n['type'] ?? null;
        if (! is_string($type) || ! array_key_exists($type, self::NODES) || $depth > 40 || ++$this->count > self::MAX_NODES) {
            return null;
        }
        if ($type === 'text') {
            $text = mb_substr((string) ($n['text'] ?? ''), 0, 20000);
            if ($text === '') {
                return null;
            }
            $marks = $this->marks((array) ($n['marks'] ?? []));

            return $marks ? ['type' => 'text', 'text' => $text, 'marks' => $marks] : ['type' => 'text', 'text' => $text];
        }

        $out = ['type' => $type];
        $attrs = $this->attrs($type, (array) ($n['attrs'] ?? []));
        if ($type === 'image' && ! isset($attrs['src'])) {
            return null;
        }
        if ($attrs) {
            $out['attrs'] = $attrs;
        }
        if (isset($n['content']) && is_array($n['content'])) {
            $children = array_values(array_filter(array_map(fn ($c) => is_array($c) ? $this->node($c, $depth + 1) : null, $n['content'])));
            if ($children) {
                $out['content'] = $children;
            }
        }

        return $out;
    }

    private function attrs(string $type, array $attrs): array
    {
        $out = [];
        foreach (self::NODES[$type] as $key) {
            $v = $attrs[$key] ?? null;
            $v = match ($key) {
                'level' => in_array((int) $v, [2, 3, 4], true) ? (int) $v : 2,
                'start' => $v !== null ? max(1, min(100000, (int) $v)) : null,
                'checked' => (bool) $v,
                'language' => is_string($v) && preg_match('/^[a-z0-9+#-]{1,20}$/i', $v) ? $v : null,
                'src' => self::safeImage($v),
                'alt', 'title' => is_string($v) && $v !== '' ? mb_substr($v, 0, 200) : null,
                'colspan', 'rowspan' => $v !== null ? max(1, min(20, (int) $v)) : null,
            };
            if ($v !== null) {
                $out[$key] = $v;
            }
        }

        return $out;
    }

    private function marks(array $marks): array
    {
        $out = [];
        foreach ($marks as $m) {
            $type = is_array($m) ? ($m['type'] ?? null) : null;
            if (! in_array($type, self::MARKS, true) || in_array($type, array_column($out, 'type'), true)) {
                continue;
            }
            if ($type === 'link') {
                $href = self::safeHref($m['attrs']['href'] ?? null);
                if ($href) {
                    $out[] = ['type' => 'link', 'attrs' => ['href' => $href]];
                }

                continue;
            }
            $out[] = ['type' => $type];
        }

        return $out;
    }

    /** Lower case without accents, so "θερμοκρασια" finds "Θερμοκρασία" on any database. */
    public static function fold(string $text): string
    {
        $text = mb_strtolower($text);
        $folded = \Normalizer::normalize($text, \Normalizer::FORM_D);

        return $folded === false ? $text : (string) preg_replace('/\p{Mn}/u', '', $folded);
    }

    /** Plain text, one block per line: for search, comparing versions and the audit trail. */
    public static function text(array $doc): string
    {
        $lines = [];
        self::collect($doc, $lines, '');

        return trim(implode("\n", $lines));
    }

    private static function collect(array $n, array &$lines, string $prefix): void
    {
        $type = $n['type'] ?? '';
        $children = (array) ($n['content'] ?? []);
        switch ($type) {
            case 'paragraph':
            case 'heading':
            case 'codeBlock':
                $lines[] = $prefix.($type === 'heading' ? str_repeat('#', (int) ($n['attrs']['level'] ?? 2)).' ' : '').self::inline($children);
                break;
            case 'listItem':
            case 'taskItem':
                $mark = $type === 'taskItem' ? (! empty($n['attrs']['checked']) ? '[x] ' : '[ ] ') : '• ';
                $first = true;
                foreach ($children as $c) {
                    self::collect($c, $lines, $first ? $prefix.$mark : $prefix.'  ');
                    $first = false;
                }
                break;
            case 'tableRow':
                $lines[] = $prefix.implode(' | ', array_map(fn ($cell) => self::inline(self::flatten($cell)), $children));
                break;
            case 'horizontalRule':
                $lines[] = '---';
                break;
            case 'image':
                $lines[] = '['.($n['attrs']['alt'] ?? 'image').']';
                break;
            case 'blockquote':
                foreach ($children as $c) {
                    self::collect($c, $lines, $prefix.'> ');
                }
                break;
            default:
                foreach ($children as $c) {
                    self::collect($c, $lines, in_array($type, ['bulletList', 'orderedList', 'taskList'], true) && $prefix !== '' ? $prefix.'  ' : $prefix);
                }
        }
    }

    private static function flatten(array $n): array
    {
        $out = [];
        foreach ((array) ($n['content'] ?? []) as $c) {
            if (($c['type'] ?? '') === 'text' || ($c['type'] ?? '') === 'hardBreak') {
                $out[] = $c;
            } else {
                $out = array_merge($out, self::flatten($c), [['type' => 'text', 'text' => ' ']]);
            }
        }

        return $out;
    }

    private static function inline(array $nodes): string
    {
        return trim(implode('', array_map(fn ($c) => ($c['type'] ?? '') === 'hardBreak' ? ' ' : (string) ($c['text'] ?? ''), $nodes)));
    }
}
