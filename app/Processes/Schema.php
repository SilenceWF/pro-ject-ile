<?php

namespace App\Processes;

/**
 * Checks a process definition (from a pack's processes/*.yaml or an admin upload) and turns it
 * into the normalised form stored in process_versions. See docs/PACK_GUIDE.md → Processes.
 */
class Schema
{
    public const TYPES = ['text', 'textarea', 'number', 'date', 'choice', 'multi'];

    private const DEFAULT_DECISIONS = [
        'accepted' => ['el' => 'Αποδοχή', 'en' => 'Accepted'],
        'accepted_with_changes' => ['el' => 'Αποδοχή με αλλαγές', 'en' => 'Accepted with changes'],
        'rejected' => ['el' => 'Απόρριψη', 'en' => 'Rejected'],
    ];

    private array $errors = [];

    private string $where = '';

    /**
     * @param  string[]  $departments  department keys that exist (or are being installed)
     * @return array{0: array, 1: string[]} [normalised definition, errors]
     */
    public function normalise(array $d, array $departments, string $where = 'process'): array
    {
        $this->errors = [];
        $this->where = $where;

        $key = (string) ($d['key'] ?? '');
        if (! preg_match('/^[a-z0-9][a-z0-9_-]{0,39}$/', $key)) {
            $this->error("'key' is required: lowercase letters, digits, '-' or '_' (max 40).");
        }
        if (blank($d['name'] ?? null)) {
            $this->error("'name' is required.");
        }
        $numbering = (string) ($d['numbering'] ?? strtoupper(substr($key, 0, 3)).'-{YYYY}-{###}');
        if (! str_contains($numbering, '{#') || ! preg_match('/^[A-Z0-9{}#Y-]+$/', $numbering) || strlen($numbering) > 30) {
            $this->error("'numbering' must contain {###} and only capitals, digits, '-', {YYYY}, e.g. NPD-{YYYY}-{###}.");
        }

        $depts = [];
        foreach ((array) ($d['departments'] ?? []) as $i => $dept) {
            $dkey = is_array($dept) ? (string) ($dept['key'] ?? '') : (string) $dept;
            if (! in_array($dkey, $departments, true)) {
                $this->error('departments item '.($i + 1).": unknown department '$dkey'.");

                continue;
            }
            $depts[] = [
                'key' => $dkey,
                'default' => (bool) ($dept['default'] ?? false),
                'tasks' => array_values(array_filter(array_map(fn ($t) => $this->text($t), (array) ($dept['tasks'] ?? [])))),
            ];
        }
        if (! $depts) {
            $this->error("'departments' needs at least one department that can join a request.");
        }
        $deptKeys = array_column($depts, 'key');

        $stages = [];
        foreach ((array) ($d['stages'] ?? []) as $i => $s) {
            $skey = (string) ($s['key'] ?? 's'.str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT));
            if (blank($s['name'] ?? null)) {
                $this->error('stages item '.($i + 1).": 'name' is required.");
            }
            if (in_array($skey, array_column($stages, 'key'), true)) {
                $this->error("stages: duplicate key '$skey'.");
            }
            foreach ((array) ($s['owners'] ?? []) as $o) {
                if (! in_array($o, $departments, true) && $o !== 'coordinator') {
                    $this->error("stage '$skey': unknown owner '$o'.");
                }
            }
            $stages[] = ['key' => $skey, 'name' => $this->text($s['name'] ?? ''), 'ref' => $this->text($s['ref'] ?? null), 'owners' => array_values((array) ($s['owners'] ?? []))];
        }
        if (count($stages) < 2) {
            $this->error("'stages' needs at least two stages.");
        }

        $decisions = [];
        foreach ((array) ($d['decisions'] ?? array_keys(self::DEFAULT_DECISIONS)) as $dec) {
            $dk = is_array($dec) ? (string) ($dec['key'] ?? '') : (string) $dec;
            $label = is_array($dec) && isset($dec['label']) ? $this->text($dec['label']) : (self::DEFAULT_DECISIONS[$dk] ?? null);
            if (! preg_match('/^[a-z0-9_]+$/', $dk) || ! $label) {
                $this->error("decisions: '$dk' needs a key (a-z, 0-9, _) and a label.");

                continue;
            }
            $decisions[] = ['key' => $dk, 'label' => $label, 'rejects' => $dk === 'rejected' || (bool) ($dec['rejects'] ?? false)];
        }

        $steps = [];
        $fieldKeys = [];
        foreach ((array) ($d['steps'] ?? []) as $i => $step) {
            $fields = [];
            foreach ((array) ($step['fields'] ?? []) as $j => $f) {
                $field = $this->field($f, 'step '.($i + 1).' field '.($j + 1), $deptKeys);
                if (in_array($field['key'], $fieldKeys, true)) {
                    $this->error("field '{$field['key']}' appears twice.");
                }
                $fieldKeys[] = $field['key'];
                $fields[] = $field;
            }
            if (! $fields) {
                $this->error('step '.($i + 1).': needs at least one field.');
            }
            $steps[] = ['name' => $this->text($step['name'] ?? ('#'.($i + 1))), 'fields' => $fields];
        }
        if (! $steps) {
            $this->error("'steps' needs at least one step with fields.");
        }
        // Conditions may only refer to fields that exist and come earlier.
        $seen = [];
        foreach ($steps as $step) {
            foreach ($step['fields'] as $f) {
                if ($f['when'] && ! in_array($f['when']['field'], $seen, true)) {
                    $this->error("field '{$f['key']}': 'when' refers to '{$f['when']['field']}', which is not an earlier field.");
                }
                $seen[] = $f['key'];
            }
        }
        $titleField = (string) ($d['title_field'] ?? ($fieldKeys[0] ?? ''));
        if (! in_array($titleField, $fieldKeys, true)) {
            $this->error("'title_field' must be the key of a field (it becomes the request title).");
        }

        $color = strtoupper((string) ($d['color'] ?? '#F08A24'));
        if (! preg_match('/^#[0-9A-F]{6}$/', $color)) {
            $this->error("'color' must be a 6-digit hex colour.");
        }

        return [[
            'key' => $key,
            'name' => $this->text($d['name'] ?? ''),
            'description' => $this->text($d['description'] ?? null),
            'numbering' => $numbering,
            'title_field' => $titleField,
            'color' => $color,
            'due_days' => max(1, (int) ($d['due_days'] ?? 7)),
            'attachments' => (bool) ($d['attachments'] ?? true),
            'departments' => $depts,
            'stages' => $stages,
            'decisions' => $decisions,
            'steps' => $steps,
            'record' => [
                'title' => $this->text($d['record']['title'] ?? null),
                'signatures' => array_values(array_map(fn ($s) => $this->text($s), (array) ($d['record']['signatures'] ?? []))),
            ],
            'coordinators' => array_values(array_map('strtolower', (array) ($d['coordinators'] ?? []))),
        ], $this->errors];
    }

    private function field(mixed $f, string $at, array $deptKeys): array
    {
        $f = (array) $f;
        $key = (string) ($f['key'] ?? '');
        if (! preg_match('/^[a-z][a-z0-9_]{0,39}$/', $key)) {
            $this->error("$at: 'key' is required (lowercase letters, digits, _).");
        }
        $type = (string) ($f['type'] ?? 'text');
        if (! in_array($type, self::TYPES, true)) {
            $this->error("field '$key': unknown type '$type' (".implode(', ', self::TYPES).').');
        }
        if (blank($f['label'] ?? null)) {
            $this->error("field '$key': 'label' is required.");
        }
        $options = [];
        foreach ((array) ($f['options'] ?? []) as $o) {
            $options[] = is_array($o) && isset($o['value'])
                ? ['value' => (string) $o['value'], 'label' => $this->text($o['label'] ?? $o['value'])]
                : ['value' => (string) (is_array($o) ? loc($o) : $o), 'label' => $this->text($o)];
        }
        if (in_array($type, ['choice', 'multi'], true) && ! $options) {
            $this->error("field '$key': a $type field needs 'options'.");
        }

        $when = null;
        if (isset($f['when'])) {
            $w = (array) $f['when'];
            $when = ['field' => (string) ($w['field'] ?? ''), 'in' => isset($w['in']) ? array_map('strval', (array) $w['in']) : null, 'not' => isset($w['not']) ? array_map('strval', (array) $w['not']) : null];
            if ($when['in'] === null && $when['not'] === null) {
                $this->error("field '$key': 'when' needs 'in' or 'not'.");
            }
        }

        // Who sees it: 'all' team departments, a list of departments, or [] for the coordinator only.
        $visible = $f['departments'] ?? 'all';
        if ($visible !== 'all') {
            $visible = array_values((array) $visible);
            foreach ($visible as $dk) {
                if (! in_array($dk, $deptKeys, true)) {
                    $this->error("field '$key': department '$dk' is not one of the process departments.");
                }
            }
        }

        return [
            'key' => $key, 'type' => $type, 'label' => $this->text($f['label'] ?? $key),
            'hint' => $this->text($f['hint'] ?? null), 'options' => $options,
            'required' => (bool) ($f['required'] ?? false), 'half' => (bool) ($f['half'] ?? false),
            'when' => $when, 'departments' => $visible,
        ];
    }

    /** Translatable text as a locale map (or null). */
    private function text(mixed $v): ?array
    {
        if ($v === null || $v === '' || $v === []) {
            return null;
        }

        return is_array($v) ? array_map('strval', $v) : [setting('default_locale', 'el') => (string) $v];
    }

    private function error(string $message): void
    {
        $this->errors[] = "{$this->where}: $message";
    }
}
