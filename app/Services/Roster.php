<?php

namespace App\Services;

use App\Models\Department;
use App\Models\User;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Reads and applies a roster: from a pack's people.csv or from an Excel/CSV upload in
 * Admin → Users → Import. Columns: name, email, role, departments, job_title, password.
 * People are matched by email; departments are added, never removed.
 */
class Roster
{
    public const COLUMNS = ['name', 'email', 'role', 'departments', 'job_title', 'password'];

    /** Read a .csv, .xlsx or .xls file into normalised rows. */
    public function read(string $path, ?string $extension = null): array
    {
        $extension = strtolower($extension ?? pathinfo($path, PATHINFO_EXTENSION));
        $table = $extension === 'csv' ? $this->csvTable($path) : $this->sheetTable($path);

        $header = array_map(fn ($h) => strtolower(trim((string) $h, " \t\n\r\0\x0B\u{FEFF}")), array_shift($table) ?? []);
        $rows = [];
        foreach ($table as $i => $cells) {
            if (trim(implode('', array_map('strval', $cells))) === '') {
                continue;
            }
            $r = [];
            foreach ($header as $n => $col) {
                $r[$col] = trim((string) ($cells[$n] ?? ''));
            }
            $departments = [];
            foreach (array_filter(array_map('trim', preg_split('/[;,]/', $r['departments'] ?? ''))) as $d) {
                $departments[rtrim($d, '*')] = str_ends_with($d, '*');
            }
            $rows[] = [
                'line' => $i + 2,
                'name' => $r['name'] ?? '',
                'email' => strtolower($r['email'] ?? '') ?: null,
                'role' => strtolower($r['role'] ?? '') ?: null,
                'job_title' => ($r['job_title'] ?? '') ?: null,
                'password' => ($r['password'] ?? '') ?: null,
                'departments' => $departments,
            ];
        }

        return $rows;
    }

    /** Problems per row, as readable sentences. $extraDepartments: keys being created alongside. */
    public function validate(array $rows, string $source = 'people.csv', array $extraDepartments = []): array
    {
        $errors = [];
        $known = array_merge($extraDepartments, Department::query()->pluck('key')->all());
        $seen = [];
        foreach ($rows as $p) {
            $at = "$source line {$p['line']}";
            if ($p['name'] === '') {
                $errors[] = "$at: 'name' is required.";
            }
            if (! $p['email']) {
                $errors[] = "$at: 'email' is required (people sign in with it).";
            } elseif (! filter_var($p['email'], FILTER_VALIDATE_EMAIL)) {
                $errors[] = "$at: '{$p['email']}' is not a valid email.";
            } elseif (isset($seen[$p['email']])) {
                $errors[] = "$at: '{$p['email']}' appears twice.";
            }
            $seen[$p['email']] = true;
            if ($p['role'] && ! in_array($p['role'], User::ROLES, true)) {
                $errors[] = "$at: unknown role '{$p['role']}' (".implode(', ', User::ROLES).').';
            }
            foreach (array_keys($p['departments']) as $key) {
                if (! in_array($key, $known, true)) {
                    $errors[] = "$at: unknown department '$key'.";
                }
            }
        }

        return $errors;
    }

    /** What applying would do: [create => [...names], update => [...names]]. */
    public function preview(array $rows): array
    {
        $existing = User::whereIn('email', array_filter(array_column($rows, 'email')))->pluck('email')->flip();

        return [
            'create' => array_values(array_map(fn ($r) => $r['name'], array_filter($rows, fn ($r) => ! isset($existing[$r['email']])))),
            'update' => array_values(array_map(fn ($r) => $r['name'], array_filter($rows, fn ($r) => isset($existing[$r['email']])))),
        ];
    }

    /** Create or update people. Returns [created, updated]. */
    public function apply(array $rows): array
    {
        [$created, $updated] = [0, 0];
        $departments = Department::query()->pluck('id', 'key');
        foreach ($rows as $p) {
            $user = User::where('email', $p['email'])->first() ?? new User(['email' => $p['email']]);
            $user->exists ? $updated++ : $created++;
            $user->fill(['name' => $p['name'], 'job_title' => $p['job_title'] ?: $user->job_title]);
            if ($p['role']) {
                $user->role = $p['role'];
            }
            if ($p['password'] && ! $user->password) {
                $user->password = $p['password'];
            }
            $user->save();

            $sync = [];
            foreach ($p['departments'] as $key => $lead) {
                if (isset($departments[$key])) {
                    $sync[$departments[$key]] = ['is_lead' => $lead];
                }
            }
            $user->departments()->syncWithoutDetaching($sync);
        }

        return [$created, $updated];
    }

    private function csvTable(string $path): array
    {
        $handle = fopen($path, 'r');
        $first = (string) fgets($handle);
        rewind($handle);
        // Excel in Greek locales saves CSV with ';'.
        $delimiter = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
        $table = [];
        while (($data = fgetcsv($handle, null, $delimiter, '"', '')) !== false) {
            $table[] = $data;
        }
        fclose($handle);

        return $table;
    }

    private function sheetTable(string $path): array
    {
        return IOFactory::load($path)->getActiveSheet()->toArray(null, true, true, false);
    }
}
