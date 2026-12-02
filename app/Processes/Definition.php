<?php

namespace App\Processes;

use Illuminate\Support\Arr;

/** A read-only view of one normalised process definition (see Schema). */
class Definition
{
    public function __construct(public readonly array $d) {}

    public function key(): string
    {
        return $this->d['key'];
    }

    public function name(): string
    {
        return loc($this->d['name']);
    }

    public function description(): string
    {
        return loc($this->d['description'] ?? null);
    }

    public function color(): string
    {
        return $this->d['color'] ?? '#F08A24';
    }

    public function titleField(): string
    {
        return $this->d['title_field'];
    }

    public function dueDays(): int
    {
        return (int) ($this->d['due_days'] ?? 7);
    }

    public function allowsAttachments(): bool
    {
        return (bool) ($this->d['attachments'] ?? true);
    }

    public function steps(): array
    {
        return $this->d['steps'];
    }

    /** @return array<string, array> every field by key, in form order */
    public function fields(): array
    {
        return collect($this->d['steps'])->flatMap(fn ($s) => $s['fields'])->keyBy('key')->all();
    }

    public function field(string $key): ?array
    {
        return $this->fields()[$key] ?? null;
    }

    public function departments(): array
    {
        return $this->d['departments'];
    }

    public function departmentKeys(): array
    {
        return array_column($this->d['departments'], 'key');
    }

    public function department(string $key): ?array
    {
        return collect($this->d['departments'])->firstWhere('key', $key);
    }

    public function stages(): array
    {
        return $this->d['stages'];
    }

    public function stage(?string $key): ?array
    {
        return collect($this->d['stages'])->firstWhere('key', $key);
    }

    public function stageIndex(?string $key): int
    {
        $i = array_search($key, array_column($this->d['stages'], 'key'), true);

        return $i === false ? 0 : $i;
    }

    public function firstStage(): string
    {
        return $this->d['stages'][0]['key'];
    }

    public function nextStage(?string $key): ?string
    {
        return $this->d['stages'][$this->stageIndex($key) + 1]['key'] ?? null;
    }

    public function lastStage(): string
    {
        return Arr::last($this->d['stages'])['key'];
    }

    public function decisions(): array
    {
        return $this->d['decisions'];
    }

    public function decision(?string $key): ?array
    {
        return collect($this->d['decisions'])->firstWhere('key', $key);
    }

    public function signatures(): array
    {
        return $this->d['record']['signatures'] ?? [];
    }

    public function recordTitle(): string
    {
        return loc($this->d['record']['title'] ?? null);
    }

    public function formatNumber(int $year, int $n): string
    {
        return preg_replace_callback('/\{(#+)\}/', fn ($m) => str_pad((string) $n, strlen($m[1]), '0', STR_PAD_LEFT),
            str_replace(['{YYYY}', '{YY}'], [(string) $year, substr((string) $year, -2)], $this->d['numbering']));
    }

    /** Is a field asked, given the answers so far? */
    public function applies(array $field, array $data): bool
    {
        $w = $field['when'] ?? null;
        if (! $w) {
            return true;
        }
        $value = $data[$w['field']] ?? null;
        $values = array_map('strval', is_array($value) ? $value : ($value === null || $value === '' ? [] : [$value]));
        if ($w['in'] !== null) {
            return (bool) array_intersect($values, $w['in']);
        }

        return ! array_intersect($values, $w['not'] ?? []) && $values !== [];
    }

    /** May someone in these departments see the field? ($all = coordinator, requester, auditor) */
    public function fieldVisible(array $field, array $departmentKeys, bool $all): bool
    {
        if ($all) {
            return true;
        }
        $visible = $field['departments'];

        return $visible === 'all' ? $departmentKeys !== [] : (bool) array_intersect($visible, $departmentKeys);
    }

    /** The display text of an answer. */
    public function display(array $field, mixed $value): string
    {
        if ($value === null || $value === '' || $value === []) {
            return '';
        }
        $label = function ($v) use ($field) {
            foreach ($field['options'] as $o) {
                if ($o['value'] === (string) $v) {
                    return loc($o['label']);
                }
            }

            return (string) $v;
        };

        return match ($field['type']) {
            'multi' => implode(', ', array_map($label, (array) $value)),
            'choice' => $label($value),
            'date' => local_date($value),
            default => (string) $value,
        };
    }
}
