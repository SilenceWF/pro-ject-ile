<?php

namespace App\Packs;

use App\Models\Department;
use App\Models\Process;
use App\Models\User;
use App\Processes\Schema;
use App\Services\Audit;
use App\Services\Roster;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;
use ZipArchive;

/**
 * Reads a company pack (a folder or a .zip of one), validates it and loads it into the
 * database. Installing is idempotent: records are matched on stable keys and updated, and
 * nothing that holds project history is ever deleted.
 *
 * See docs/PACK_GUIDE.md for the format.
 */
class PackLoader
{
    public const FONTS = ['commissioner', 'manrope'];

    private const COLOR_KEYS = ['primary', 'primary_dark', 'on_primary', 'header', 'canvas', 'surface'];

    private array $errors = [];

    public function __construct(private Settings $settings, private Roster $roster) {}

    /** Resolve a folder or zip to a pack folder (the one containing pack.yaml). */
    public function resolve(string $path): string
    {
        if (is_file($path)) {
            $target = storage_path('app/pack-uploads/'.Str::random(12));
            File::ensureDirectoryExists($target);
            $zip = new ZipArchive;
            if ($zip->open($path) !== true) {
                throw new PackException([__('pack.errors.bad_zip')]);
            }
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);
                if (str_contains($name, '..') || str_starts_with($name, '/')) {
                    throw new PackException([__('pack.errors.bad_zip')]);
                }
            }
            $zip->extractTo($target);
            $zip->close();
            $path = $target;
        }

        if (! is_dir($path)) {
            throw new PackException([__('pack.errors.not_found', ['path' => $path])]);
        }
        if (is_file($path.'/pack.yaml')) {
            return $path;
        }
        // Zips usually wrap the pack in one top-level folder.
        foreach (File::directories($path) as $dir) {
            if (is_file($dir.'/pack.yaml')) {
                return $dir;
            }
        }

        throw new PackException([__('pack.errors.no_manifest')]);
    }

    /** Parse and validate. Returns the parsed pack; throws PackException listing every problem. */
    public function read(string $path): array
    {
        $dir = $this->resolve($path);
        $this->errors = [];

        $pack = [
            'dir' => $dir,
            'manifest' => $this->yaml($dir, 'pack.yaml') ?? [],
            'departments' => $this->yaml($dir, 'departments.yaml', optional: true) ?? [],
            'people' => is_file($dir.'/people.csv') ? $this->roster->read($dir.'/people.csv', 'csv') : [],
            'processes' => [],
        ];
        $files = glob($dir.'/processes/*.{yaml,yml}', GLOB_BRACE) ?: [];
        sort($files, SORT_NATURAL);
        foreach ($files as $file) {
            $pack['processes']['processes/'.basename($file)] = $this->yaml($dir, 'processes/'.basename($file)) ?? [];
        }

        $this->validate($pack);

        if ($this->errors) {
            throw new PackException($this->errors);
        }

        return $pack;
    }

    /** Install a pack. Returns counts of what was loaded. */
    public function install(string $path): array
    {
        $pack = $this->read($path);
        $m = $pack['manifest'];

        $summary = DB::transaction(function () use ($pack) {
            $this->storeSettings($pack);

            $departmentIds = [];
            foreach (array_values($pack['departments']) as $i => $d) {
                $departmentIds[$d['key']] = Department::updateOrCreate(['key' => $d['key']], [
                    'name' => $this->tr($d['name']),
                    'color' => strtoupper($d['color'] ?? '#64748B'),
                    'notify_email' => isset($d['notify_email']) ? strtolower((string) $d['notify_email']) : null,
                    'sort_order' => $i + 1,
                ])->id;
            }

            [$created, $updated] = $this->roster->apply($pack['people']);

            foreach ($pack['processes'] as $definition) {
                $process = Process::firstOrCreate(['key' => $definition['key']], ['name' => $definition['name']]);
                $process->publish($definition, 'pack');
                // Coordinators named in the pack are only a starting point; Admin → Processes manages them.
                if ($definition['coordinators'] && ! $process->coordinators()->exists()) {
                    $process->coordinators()->sync(User::whereIn('email', $definition['coordinators'])->pluck('id'));
                }
            }

            return [
                'departments' => count($pack['departments']),
                'people_created' => $created,
                'people_updated' => $updated,
                'processes' => count($pack['processes']),
            ];
        });

        Audit::log('pack.installed', null, ['slug' => $m['slug'], 'version' => $m['version'] ?? null] + $summary);

        return $summary;
    }

    private function storeSettings(array $pack): void
    {
        $m = $pack['manifest'];
        $dir = $pack['dir'];

        // A logo or favicon uploaded in Admin → Settings wins over the pack's.
        $current = (array) $this->settings->get('branding', []);
        $files = [];
        foreach (['logo', 'favicon'] as $kind) {
            $keepAdmin = ($current[$kind.'_source'] ?? null) === 'admin';
            $files[$kind] = $keepAdmin ? ($current[$kind] ?? null) : null;
            $files[$kind.'_source'] = $keepAdmin ? 'admin' : null;
            $source = $m['branding'][$kind] ?? null;
            if (! $keepAdmin && $source && is_file($dir.'/'.$source)) {
                $files[$kind] = $kind.'.'.strtolower(pathinfo($source, PATHINFO_EXTENSION));
                File::ensureDirectoryExists(storage_path('app/pack/branding'));
                File::copy($dir.'/'.$source, storage_path('app/pack/branding/'.$files[$kind]));
            }
        }

        $this->settings->set('pack', ['slug' => $m['slug'], 'version' => (string) ($m['version'] ?? '1'), 'installed_at' => now()->toIso8601String()]);
        $this->settings->set('company', $m['company']);
        $this->settings->set('locales', array_values($m['locales'] ?? ['el', 'en']));
        $this->settings->set('default_locale', $m['default_locale'] ?? ($m['locales'][0] ?? 'el'));
        $this->settings->set('timezone', $m['timezone'] ?? 'Europe/Athens');
        $this->settings->set('branding', array_filter($files + [
            'font' => $m['branding']['font'] ?? 'commissioner',
            'colors' => self::normaliseColors((array) ($m['branding']['colors'] ?? [])),
        ], fn ($v) => $v !== null));
        $this->settings->set('projects', [
            'default_visibility' => $m['projects']['default_visibility'] ?? 'members',
        ]);
    }

    /**
     * Colours are given per theme (colors.light / colors.dark). A flat list is read as the
     * light theme; the dark theme then falls back to the built-in dark palette.
     */
    public static function normaliseColors(array $colors): array
    {
        if (! isset($colors['light']) && ! isset($colors['dark'])) {
            $colors = ['light' => $colors];
        }

        return [
            'light' => array_change_key_case((array) ($colors['light'] ?? [])),
            'dark' => array_change_key_case((array) ($colors['dark'] ?? [])),
        ];
    }

    private function validate(array &$pack): void
    {
        $m = $pack['manifest'];
        foreach (['slug', 'company.name', 'locales'] as $key) {
            if (blank(data_get($m, $key))) {
                $this->errors[] = "pack.yaml: '$key' is required.";
            }
        }
        if (isset($m['slug']) && ! preg_match('/^[a-z0-9][a-z0-9_-]*$/', (string) $m['slug'])) {
            $this->errors[] = "pack.yaml: 'slug' may contain only lowercase letters, digits, '-' and '_'.";
        }
        foreach (self::normaliseColors((array) data_get($m, 'branding.colors', [])) as $theme => $colors) {
            foreach ($colors as $name => $hex) {
                if (! in_array($name, self::COLOR_KEYS, true)) {
                    $this->errors[] = "pack.yaml: branding.colors.$theme.$name is not a known colour (".implode(', ', self::COLOR_KEYS).').';
                } elseif (! preg_match('/^#[0-9a-fA-F]{6}$/', (string) $hex)) {
                    $this->errors[] = "pack.yaml: branding.colors.$theme.$name must be a 6-digit hex colour like #F08A24.";
                }
            }
        }
        if (isset($m['branding']['font']) && ! in_array($m['branding']['font'], self::FONTS, true)) {
            $this->errors[] = 'pack.yaml: branding.font must be one of: '.implode(', ', self::FONTS).'.';
        }
        foreach (['logo', 'favicon'] as $kind) {
            $file = $m['branding'][$kind] ?? null;
            if ($file && ! is_file($pack['dir'].'/'.$file)) {
                $this->errors[] = "pack.yaml: branding.$kind '$file' was not found in the pack.";
            }
        }

        $keys = [];
        foreach (array_values($pack['departments']) as $i => $d) {
            $where = 'departments.yaml item '.($i + 1);
            if (blank($d['key'] ?? null) || blank($d['name'] ?? null)) {
                $this->errors[] = "$where: 'key' and 'name' are required.";

                continue;
            }
            if (! preg_match('/^[a-z0-9_-]+$/', (string) $d['key'])) {
                $this->errors[] = "$where: key '{$d['key']}' may contain only lowercase letters, digits, '-' and '_'.";
            }
            if (in_array($d['key'], $keys, true)) {
                $this->errors[] = "$where: duplicate key '{$d['key']}'.";
            }
            $keys[] = $d['key'];
            if (isset($d['color']) && ! preg_match('/^#[0-9a-fA-F]{6}$/', (string) $d['color'])) {
                $this->errors[] = "$where: color must be a 6-digit hex colour.";
            }
            if (isset($d['notify_email']) && ! filter_var($d['notify_email'], FILTER_VALIDATE_EMAIL)) {
                $this->errors[] = "$where: notify_email is not a valid address.";
            }
        }

        array_push($this->errors, ...$this->roster->validate($pack['people'], 'people.csv', $keys));

        $known = array_values(array_unique(array_merge($keys, Department::query()->pluck('key')->all())));
        $processKeys = [];
        foreach ($pack['processes'] as $file => $raw) {
            [$definition, $errors] = app(Schema::class)->normalise($raw, $known, $file);
            array_push($this->errors, ...$errors);
            if (in_array($definition['key'], $processKeys, true)) {
                $this->errors[] = "$file: another process already uses the key '{$definition['key']}'.";
            }
            $processKeys[] = $definition['key'];
            $pack['processes'][$file] = $definition;
        }
    }

    private function yaml(string $dir, string $file, bool $optional = false): ?array
    {
        $path = $dir.'/'.$file;
        if (! is_file($path)) {
            if (! $optional) {
                $this->errors[] = "$file: file is missing.";
            }

            return null;
        }
        try {
            $data = Yaml::parseFile($path);
        } catch (ParseException $e) {
            $this->errors[] = "$file: ".$e->getMessage();

            return null;
        }

        return is_array($data) ? $data : [];
    }

    /** Normalise a translatable value to a locale map. */
    private function tr(mixed $value): array
    {
        return is_array($value) ? $value : [$this->settings->get('default_locale', 'el') => (string) $value];
    }
}
