<?php

namespace App\Processes;

/**
 * Checks a process definition (from a pack's processes/*.yaml, an admin upload or the process
 * builder) and turns it into the normalised form stored in process_versions. Every problem has
 * a path (e.g. steps.0.fields.2) so the builder can point at it. See docs/PACK_GUIDE.md → Processes.
 */
class Schema
{
    public const TYPES = ['text', 'textarea', 'number', 'date', 'choice', 'multi'];

    private const DEFAULT_DECISIONS = [
        'accepted' => ['el' => 'Αποδοχή', 'en' => 'Accepted'],
        'accepted_with_changes' => ['el' => 'Αποδοχή με αλλαγές', 'en' => 'Accepted with changes'],
        'rejected' => ['el' => 'Απόρριψη', 'en' => 'Rejected'],
    ];

    /** @var array<int, array{path: string, message: string}> */
    private array $issues = [];

    private string $where = '';

    private string $locale = 'en';

    /**
     * @param  string[]  $departments  department keys that exist (or are being installed)
     * @param  string  $locale  language of the messages (packs: English; the builder: the admin's)
     * @return array{0: array, 1: string[]} [normalised definition, errors]
     */
    public function normalise(array $d, array $departments, string $where = 'process', string $locale = 'en'): array
    {
        $this->issues = [];
        $this->where = $where;
        $this->locale = $locale;

        $key = (string) ($d['key'] ?? '');
        if (! preg_match('/^[a-z0-9][a-z0-9_-]{0,39}$/', $key)) {
            $this->error('key', 'key');
        }
        if (blank($this->text($d['name'] ?? null))) {
            $this->error('name', 'name');
        }
        $numbering = (string) ($d['numbering'] ?? strtoupper(substr($key, 0, 3)).'-{YYYY}-{###}');
        if (! str_contains($numbering, '{#') || ! preg_match('/^[A-Z0-9{}#Y-]+$/', $numbering) || strlen($numbering) > 30) {
            $this->error('numbering', 'numbering');
        }

        $depts = [];
        foreach ((array) ($d['departments'] ?? []) as $i => $dept) {
            $dkey = is_array($dept) ? (string) ($dept['key'] ?? '') : (string) $dept;
            if (! in_array($dkey, $departments, true)) {
                $this->error("departments.$i", 'unknown_department_item', ['n' => $i + 1, 'department' => $dkey]);

                continue;
            }
            if (in_array($dkey, array_column($depts, 'key'), true)) {
                $this->error("departments.$i", 'duplicate_department', ['department' => $dkey]);

                continue;
            }
            $depts[] = [
                'key' => $dkey,
                'default' => (bool) ($dept['default'] ?? false),
                'tasks' => array_values(array_filter(array_map(fn ($t) => $this->text($t), (array) ($dept['tasks'] ?? [])))),
            ];
        }
        if (! $depts) {
            $this->error('departments', 'no_departments');
        }
        $deptKeys = array_column($depts, 'key');

        $stages = [];
        foreach (array_values((array) ($d['stages'] ?? [])) as $i => $s) {
            $skey = (string) ($s['key'] ?? '') ?: 's'.str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT);
            if (blank($this->text($s['name'] ?? null))) {
                $this->error("stages.$i", 'stage_name', ['n' => $i + 1]);
            }
            if (! preg_match('/^[a-z0-9_-]{1,40}$/', $skey)) {
                $this->error("stages.$i", 'stage_key', ['key' => $skey]);
            }
            if (in_array($skey, array_column($stages, 'key'), true)) {
                $this->error("stages.$i", 'duplicate_stage', ['key' => $skey]);
            }
            foreach ((array) ($s['owners'] ?? []) as $o) {
                if (! in_array($o, $departments, true) && $o !== 'coordinator') {
                    $this->error("stages.$i", 'unknown_owner', ['stage' => $skey, 'owner' => $o]);
                }
            }
            $stage = ['key' => $skey, 'name' => $this->text($s['name'] ?? ''), 'ref' => $this->text($s['ref'] ?? null), 'owners' => array_values(array_unique((array) ($s['owners'] ?? [])))];
            // Flow (all optional): skip by answers, explicit next stages, join, gates, routes by decision.
            if (! empty($s['when'])) {
                $w = (array) $s['when'];
                $in = isset($w['in']) ? array_values(array_map('strval', (array) $w['in'])) : null;
                $not = isset($w['not']) ? array_values(array_map('strval', (array) $w['not'])) : null;
                $stage['when'] = ['field' => (string) ($w['field'] ?? ''), 'in' => $in ?: null, 'not' => $not ?: null];
            }
            if (isset($s['next']) && $s['next'] !== null && $s['next'] !== []) {
                $stage['next'] = array_values(array_unique(array_map('strval', (array) $s['next'])));
            }
            if (! empty($s['join'])) {
                $stage['join'] = true;
            }
            $req = (array) ($s['requires'] ?? []);
            if (! empty($req['decision']) || ! empty($req['tasks_done'])) {
                $stage['requires'] = array_filter(['decision' => (bool) ($req['decision'] ?? false), 'tasks_done' => array_values(array_unique(array_map('strval', (array) ($req['tasks_done'] ?? []))))]);
            }
            if (! empty($s['routes']) && is_array($s['routes'])) {
                $stage['routes'] = array_map('strval', $s['routes']);
            }
            $stages[] = $stage;
        }
        if (count($stages) < 2) {
            $this->error('stages', 'two_stages');
        }

        $decisions = [];
        foreach (array_values((array) ($d['decisions'] ?? array_keys(self::DEFAULT_DECISIONS))) as $i => $dec) {
            $dk = is_array($dec) ? (string) ($dec['key'] ?? '') : (string) $dec;
            $label = is_array($dec) && isset($dec['label']) ? $this->text($dec['label']) : (self::DEFAULT_DECISIONS[$dk] ?? null);
            if (! preg_match('/^[a-z0-9_]+$/', $dk) || ! $label) {
                $this->error("decisions.$i", 'decision', ['key' => $dk]);

                continue;
            }
            if (in_array($dk, array_column($decisions, 'key'), true)) {
                $this->error("decisions.$i", 'duplicate_decision', ['key' => $dk]);

                continue;
            }
            $decisions[] = ['key' => $dk, 'label' => $label, 'rejects' => $dk === 'rejected' || (bool) ($dec['rejects'] ?? false)];
        }
        if (! $decisions) {
            $this->error('decisions', 'no_decisions');
        }

        $steps = [];
        $fieldKeys = [];
        foreach (array_values((array) ($d['steps'] ?? [])) as $i => $step) {
            $fields = [];
            foreach (array_values((array) ($step['fields'] ?? [])) as $j => $f) {
                $path = "steps.$i.fields.$j";
                $field = $this->field($f, $path, 'step '.($i + 1).' field '.($j + 1), $deptKeys);
                if ($field['key'] !== '' && in_array($field['key'], $fieldKeys, true)) {
                    $this->error($path, 'duplicate_field', ['field' => $field['key']]);
                }
                $fieldKeys[] = $field['key'];
                $fields[] = $field + ['_path' => $path];
            }
            if (! $fields) {
                $this->error("steps.$i", 'empty_step', ['n' => $i + 1]);
            }
            $steps[] = ['name' => $this->text($step['name'] ?? null) ?? ['en' => '#'.($i + 1)], 'fields' => $fields];
        }
        if (! $steps) {
            $this->error('steps', 'no_steps');
        }
        // Conditions may only refer to choice fields that exist and come earlier.
        $seen = [];
        foreach ($steps as &$step) {
            foreach ($step['fields'] as &$f) {
                if ($f['when']) {
                    $source = $seen[$f['when']['field']] ?? null;
                    if (! $source) {
                        $this->error($f['_path'], 'when_earlier', ['field' => $f['key'], 'source' => $f['when']['field']]);
                    } elseif (! in_array($source['type'], ['choice', 'multi'], true)) {
                        $this->error($f['_path'], 'when_choice', ['field' => $f['key'], 'source' => $f['when']['field']]);
                    }
                }
                $seen[$f['key']] = $f;
                unset($f['_path']);
            }
            unset($f);
        }
        unset($step);
        $titleField = (string) ($d['title_field'] ?? ($fieldKeys[0] ?? ''));
        if (! in_array($titleField, $fieldKeys, true)) {
            $this->error('title_field', 'title_field');
        }

        $this->flow($stages, $decisions, $seen, $deptKeys);
        $layout = [];
        foreach ((array) ($d['layout'] ?? []) as $k => $xy) {
            if (in_array((string) $k, array_column($stages, 'key'), true) && is_array($xy) && count($xy) === 2) {
                $layout[(string) $k] = [(int) round((float) $xy[0]), (int) round((float) $xy[1])];
            }
        }

        $color = strtoupper((string) ($d['color'] ?? '#F08A24'));
        if (! preg_match('/^#[0-9A-F]{6}$/', $color)) {
            $this->error('color', 'color');
        }

        return [[
            'key' => $key,
            'name' => $this->text($d['name'] ?? '') ?? [],
            'description' => $this->text($d['description'] ?? null),
            'numbering' => $numbering,
            'title_field' => $titleField,
            'color' => $color,
            'due_days' => min(365, max(1, (int) ($d['due_days'] ?? 7))),
            'attachments' => (bool) ($d['attachments'] ?? true),
            'departments' => $depts,
            'stages' => $stages,
            'layout' => $layout ?: null,
            'decisions' => $decisions,
            'steps' => $steps,
            'record' => [
                'title' => $this->text($d['record']['title'] ?? null),
                'signatures' => array_values(array_filter(array_map(fn ($s) => $this->text($s), (array) ($d['record']['signatures'] ?? [])))),
            ],
            'coordinators' => array_values(array_map('strtolower', (array) ($d['coordinators'] ?? []))),
        ], array_map(fn ($i) => "{$this->where}: {$i['message']}", $this->issues)];
    }

    /** The problems of the last normalise() call, each with the path it belongs to. */
    public function issues(): array
    {
        return $this->issues;
    }

    /**
     * The stage graph: targets exist, routes name real decisions, conditions point at choice
     * fields, gates at process departments; every stage is reachable and can reach the end.
     */
    private function flow(array $stages, array $decisions, array $fields, array $deptKeys): void
    {
        $keys = array_column($stages, 'key');
        if (! $keys) {
            return;
        }
        $targets = fn ($t) => in_array($t, $keys, true) || in_array($t, Definition::TERMINALS, true);
        $decisionKeys = array_column($decisions, 'key');
        foreach ($stages as $i => $s) {
            $path = "stages.$i";
            foreach ($s['next'] ?? [] as $t) {
                if (! $targets($t)) {
                    $this->error($path, 'stage_target', ['stage' => $s['key'], 'target' => $t]);
                }
            }
            foreach ($s['routes'] ?? [] as $dk => $t) {
                if (! in_array($dk, $decisionKeys, true)) {
                    $this->error($path, 'route_decision', ['stage' => $s['key'], 'decision' => $dk]);
                }
                if (! $targets($t)) {
                    $this->error($path, 'stage_target', ['stage' => $s['key'], 'target' => $t]);
                }
            }
            foreach ($s['requires']['tasks_done'] ?? [] as $dk) {
                if (! in_array($dk, $deptKeys, true)) {
                    $this->error($path, 'gate_department', ['stage' => $s['key'], 'department' => $dk]);
                }
            }
            if (isset($s['when'])) {
                if ($i === 0) {
                    $this->error($path, 'first_when');
                }
                $source = $fields[$s['when']['field']] ?? null;
                if (! $source || ! in_array($source['type'], ['choice', 'multi'], true)) {
                    $this->error($path, 'stage_when', ['stage' => $s['key'], 'field' => $s['when']['field']]);
                } elseif (! $s['when']['in'] && ! $s['when']['not']) {
                    $this->error($path, 'when_values', ['field' => $s['key']]);
                }
            }
        }
        $def = new Definition(['stages' => $stages]);
        $reached = $def->reachableFrom($keys[0]);
        foreach ($stages as $i => $s) {
            if (! in_array($s['key'], $reached, true)) {
                $this->error("stages.$i", 'stage_unreachable', ['stage' => $s['key']]);
            } elseif (! array_intersect($def->reachableFrom($s['key']), Definition::TERMINALS)) {
                $this->error("stages.$i", 'stage_dead_end', ['stage' => $s['key']]);
            }
        }
    }

    private function field(mixed $f, string $path, string $at, array $deptKeys): array
    {
        $f = (array) $f;
        $key = (string) ($f['key'] ?? '');
        if (! preg_match('/^[a-z][a-z0-9_]{0,39}$/', $key)) {
            $this->error($path, 'field_key', ['at' => $at]);
        }
        $type = (string) ($f['type'] ?? 'text');
        if (! in_array($type, self::TYPES, true)) {
            $this->error($path, 'field_type', ['field' => $key, 'type' => $type, 'types' => implode(', ', self::TYPES)]);
        }
        if (blank($this->text($f['label'] ?? null))) {
            $this->error($path, 'field_label', ['field' => $key]);
        }
        $options = [];
        foreach ((array) ($f['options'] ?? []) as $o) {
            $option = is_array($o) && array_key_exists('value', $o)
                ? ['value' => (string) $o['value'], 'label' => $this->text($o['label'] ?? null) ?? $this->text((string) $o['value'])]
                : ['value' => (string) (is_array($o) ? loc($o) : $o), 'label' => $this->text($o)];
            if ($option['value'] === '' || ! $option['label']) {
                $this->error($path, 'option_empty', ['field' => $key]);

                continue;
            }
            if (in_array($option['value'], array_column($options, 'value'), true)) {
                $this->error($path, 'option_duplicate', ['field' => $key, 'value' => $option['value']]);

                continue;
            }
            $options[] = $option;
        }
        if (in_array($type, ['choice', 'multi'], true) && ! $options) {
            $this->error($path, 'options', ['field' => $key, 'type' => $type]);
        }

        $when = null;
        if (! empty($f['when'])) {
            $w = (array) $f['when'];
            $in = isset($w['in']) ? array_values(array_map('strval', (array) $w['in'])) : null;
            $not = isset($w['not']) ? array_values(array_map('strval', (array) $w['not'])) : null;
            $when = ['field' => (string) ($w['field'] ?? ''), 'in' => $in, 'not' => $not];
            if (($in === null || $in === []) && ($not === null || $not === [])) {
                $this->error($path, 'when_values', ['field' => $key]);
            }
        }

        // Who sees it: 'all' team departments, a list of departments, or [] for the coordinator only.
        $visible = $f['departments'] ?? 'all';
        if ($visible !== 'all') {
            $visible = array_values((array) $visible);
            foreach ($visible as $dk) {
                if (! in_array($dk, $deptKeys, true)) {
                    $this->error($path, 'field_department', ['field' => $key, 'department' => $dk]);
                }
            }
        }

        return [
            'key' => $key, 'type' => $type, 'label' => $this->text($f['label'] ?? null) ?? [$this->locale => $key],
            'hint' => $this->text($f['hint'] ?? null), 'options' => $options,
            'required' => (bool) ($f['required'] ?? false), 'half' => (bool) ($f['half'] ?? false),
            'when' => $when, 'departments' => $visible,
        ];
    }

    /** Translatable text as a locale map without empty languages (or null). */
    private function text(mixed $v): ?array
    {
        if (is_array($v)) {
            $v = array_filter(array_map(fn ($s) => trim((string) $s), $v), fn ($s) => $s !== '');

            return $v ?: null;
        }
        $v = trim((string) $v);

        return $v === '' ? null : [setting('default_locale', 'el') => $v];
    }

    private function error(string $path, string $key, array $params = []): void
    {
        $this->issues[] = ['path' => $path, 'message' => __('process.schema.'.$key, $params, $this->locale)];
    }
}
