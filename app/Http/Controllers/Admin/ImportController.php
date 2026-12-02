<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Audit;
use App\Services\Roster;
use App\Support\SystemCheck;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Throwable;

/** Import people from an Excel or CSV file: upload, check, preview, then apply. */
class ImportController extends Controller
{
    public function show(Request $request, Roster $roster)
    {
        $token = $request->query('token');
        $path = $token ? $this->path($token) : null;
        $rows = $path && is_file($path) ? $roster->read($path) : null;

        return view('admin.import', [
            'token' => $rows !== null ? $token : null,
            'rows' => $rows,
            'errors_list' => $rows !== null ? $roster->validate($rows, __('admin.import.file')) : [],
            'preview' => $rows !== null ? $roster->preview($rows) : null,
        ]);
    }

    public function upload(Request $request, Roster $roster, SystemCheck $system)
    {
        $request->validate(['file' => 'required|file|max:10240|extensions:xlsx,xls,csv']);
        $ext = strtolower($request->file('file')->getClientOriginalExtension());
        if ($ext !== 'csv' && ($missing = array_merge($system->missingFor('zip'), $system->missingFor('excel')))) {
            return back()->withErrors(['file' => __('admin.system.missing', ['ext' => implode(', ', $missing)])]);
        }

        $token = Str::random(24);
        File::ensureDirectoryExists(dirname($this->path($token)));
        $request->file('file')->move(dirname($this->path($token)), basename($this->path($token, $ext)));

        try {
            $roster->read($this->path($token));
        } catch (Throwable $e) {
            File::delete($this->path($token));

            return back()->withErrors(['file' => __('admin.import.unreadable', ['error' => $e->getMessage()])]);
        }

        return redirect()->route('admin.import', ['token' => $token]);
    }

    public function apply(Request $request, Roster $roster)
    {
        $token = (string) $request->input('token');
        $path = $this->path($token);
        abort_unless($path && is_file($path), 404);
        $rows = $roster->read($path);
        if ($errors = $roster->validate($rows, __('admin.import.file'))) {
            return redirect()->route('admin.import', ['token' => $token])->withErrors($errors);
        }

        [$created, $updated] = $roster->apply($rows);
        File::delete($path);
        Audit::log('roster.imported', null, ['created' => $created, 'updated' => $updated, 'rows' => count($rows)]);

        return redirect()->route('admin.users.index')->with('status', __('admin.import.done', ['created' => $created, 'updated' => $updated]));
    }

    /** A ready-to-fill CSV with the expected columns (opens in Excel). */
    public function template()
    {
        $csv = "\u{FEFF}".implode(',', array_slice(Roster::COLUMNS, 0, 5))."\n".'Jane Doe,jane.doe@example.com,member,quality;rnd*,Quality Engineer'."\n";

        return response($csv, 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="people-template.csv"']);
    }

    /** Uploaded files live outside the web root, named by a random token. */
    private function path(string $token, ?string $ext = null): ?string
    {
        if (! preg_match('/^[A-Za-z0-9]{24}$/', $token)) {
            return null;
        }
        $dir = storage_path('app/private/imports');
        if ($ext) {
            return "$dir/$token.$ext";
        }

        return collect(['xlsx', 'xls', 'csv'])->map(fn ($e) => "$dir/$token.$e")->first(fn ($p) => is_file($p)) ?? "$dir/$token.csv";
    }
}
