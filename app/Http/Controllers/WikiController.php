<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\WikiFile;
use App\Models\WikiPage;
use App\Models\WikiSpace;
use App\Notifications\Mentioned;
use App\Services\Audit;
use App\Support\Slug;
use App\Wiki\Access;
use App\Wiki\Diff;
use App\Wiki\Document;
use App\Wiki\Pages;
use App\Wiki\Renderer;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** The wiki: company spaces and project wikis, pages with versions, search, files and PDF. */
class WikiController extends Controller
{
    public function __construct(private Pages $pages) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $spaces = Access::readable($user);
        $ids = $spaces->pluck('id')->all() ?: [0];

        return view('wiki.index', [
            'company' => $spaces->whereNull('project_id')->values(),
            'projects' => $spaces->whereNotNull('project_id')->values(),
            'counts' => WikiPage::whereIn('space_id', $ids)->selectRaw('space_id, count(*) as n')->groupBy('space_id')->pluck('n', 'space_id'),
            'recent' => WikiPage::whereIn('space_id', $ids)->with(['space.project', 'author'])->latest('updated_at')->limit(12)->get(),
            'canCreate' => $user->isAdmin(),
        ]);
    }

    public function search(Request $request)
    {
        $user = $request->user();
        $q = trim(Str::limit((string) $request->query('q'), 100, ''));
        $spaces = Access::readable($user);
        $only = $request->query('space') ? $spaces->firstWhere('key', $request->query('space')) : null;
        $results = collect();
        if (mb_strlen($q) >= 2) {
            $results = WikiPage::whereIn('space_id', $only ? [$only->id] : ($spaces->pluck('id')->all() ?: [0]))
                ->where('search_text', 'like', '%'.addcslashes(Document::fold($q), '%_\\').'%')
                ->with('space.project')->latest('updated_at')->limit(50)->get()
                ->sortBy(fn (WikiPage $p) => str_contains(Document::fold($p->title), Document::fold($q)) ? 0 : 1)->values()
                ->map(fn (WikiPage $p) => ['page' => $p, 'excerpt' => $this->excerpt((string) $p->body_text, $q)]);
        }

        return view('wiki.search', ['q' => $q, 'results' => $results, 'space' => $only]);
    }

    public function space(Request $request, WikiSpace $space)
    {
        $this->authorizeRead($request, $space);
        $first = $space->pages()->whereNull('parent_id')->orderBy('position')->first();
        if ($first) {
            return redirect()->to($first->url());
        }

        return view('wiki.page', $this->layout($request, $space) + ['page' => null]);
    }

    public function page(Request $request, WikiSpace $space, string $slug)
    {
        $this->authorizeRead($request, $space);
        $page = $space->pages()->where('slug', $slug)->with(['author', 'comments.user', 'files'])->firstOrFail();
        $user = $request->user();

        return view('wiki.page', $this->layout($request, $space, $page) + [
            'page' => $page,
            'html' => (new Renderer($user, $space))->html($page->body),
            'backlinks' => $page->backlinks()->with('space.project')->get()->filter(fn (WikiPage $p) => Access::canRead($p->space, $user))->values(),
            'children' => $page->children()->get(),
        ]);
    }

    public function create(Request $request, WikiSpace $space)
    {
        $this->authorizeWrite($request, $space);
        $parent = $request->query('parent') ? $space->pages()->find($request->query('parent')) : null;

        return view('wiki.edit', $this->layout($request, $space) + ['page' => null, 'parent' => $parent]);
    }

    public function store(Request $request, WikiSpace $space)
    {
        $this->authorizeWrite($request, $space);
        $data = $request->validate(['title' => 'required|string|max:200', 'body' => 'nullable|array', 'parent_id' => 'nullable|integer']);
        $parent = isset($data['parent_id']) ? $space->pages()->findOrFail($data['parent_id']) : null;
        $page = $this->pages->create($space, trim($data['title']), $data['body'] ?? null, $request->user(), $parent);
        $this->claimFiles($space, $page, $request);

        return response()->json(['url' => $page->url(), 'revision' => $page->revision]);
    }

    public function edit(Request $request, WikiSpace $space, string $slug)
    {
        $this->authorizeWrite($request, $space);
        $page = $space->pages()->where('slug', $slug)->firstOrFail();

        return view('wiki.edit', $this->layout($request, $space, $page) + ['page' => $page, 'parent' => $page->parent]);
    }

    public function update(Request $request, WikiSpace $space, string $slug)
    {
        $this->authorizeWrite($request, $space);
        $page = $space->pages()->where('slug', $slug)->firstOrFail();
        $data = $request->validate(['title' => 'required|string|max:200', 'body' => 'nullable|array', 'summary' => 'nullable|string|max:255', 'base' => 'required|integer|min:0']);
        $revision = $this->pages->save($page, trim($data['title']), $data['body'] ?? null, $data['summary'] ?? null, $request->user(), (int) $data['base']);
        if (! $revision) {
            $page->refresh()->load('author');

            return response()->json([
                'message' => __('wiki.conflict', ['name' => $page->author?->name ?? '—', 'time' => local_dt($page->updated_at, 'H:i')]),
                'compare' => route('wiki.compare', [$space, $page->slug, 'from' => $data['base'], 'to' => $page->revision]),
            ], 409);
        }
        $this->claimFiles($space, $page, $request);

        return response()->json(['url' => $page->url(), 'revision' => $revision->number]);
    }

    /** Drag in the page tree. */
    public function move(Request $request, WikiSpace $space, string $slug)
    {
        $this->authorizeWrite($request, $space);
        $page = $space->pages()->where('slug', $slug)->firstOrFail();
        $data = $request->validate(['parent_id' => 'nullable|integer', 'before' => 'nullable|integer']);
        $parent = isset($data['parent_id']) ? $space->pages()->findOrFail($data['parent_id']) : null;
        $ok = $this->pages->move($page, $parent, $data['before'] ?? null);
        if (! $request->expectsJson()) {
            return $ok ? back()->with('status', __('wiki.moved')) : back()->withErrors(['page' => __('wiki.cycle')]);
        }
        abort_unless($ok, 422, __('wiki.cycle'));

        return response()->json(['ok' => true]);
    }

    public function destroy(Request $request, WikiSpace $space, string $slug)
    {
        $this->authorizeWrite($request, $space);
        $page = $space->pages()->where('slug', $slug)->firstOrFail();
        if (! $this->pages->trash($page, $request->user())) {
            return back()->withErrors(['page' => __('wiki.has_children')]);
        }

        return redirect()->route('wiki.space', $space)->with('status', __('wiki.trashed', ['title' => $page->title]));
    }

    public function trash(Request $request, WikiSpace $space)
    {
        $this->authorizeWrite($request, $space);

        return view('wiki.trash', $this->layout($request, $space) + [
            'trashed' => $space->pages()->onlyTrashed()->with('author')->latest('deleted_at')->get(),
        ]);
    }

    public function untrash(Request $request, WikiSpace $space, int $id)
    {
        $this->authorizeWrite($request, $space);
        $page = $space->pages()->onlyTrashed()->findOrFail($id);
        $this->pages->untrash($page, $request->user());

        return redirect()->to($page->url())->with('status', __('wiki.untrashed'));
    }

    public function purge(Request $request, WikiSpace $space, int $id)
    {
        abort_unless($request->user()->isAdmin(), 403);
        $this->pages->purge($space->pages()->onlyTrashed()->findOrFail($id), $request->user());

        return back()->with('status', __('wiki.purged'));
    }

    public function history(Request $request, WikiSpace $space, string $slug)
    {
        $this->authorizeRead($request, $space);
        $page = $space->pages()->where('slug', $slug)->firstOrFail();

        return view('wiki.history', $this->layout($request, $space, $page) + ['page' => $page, 'revisions' => $page->revisions()->with('user')->get()]);
    }

    public function revision(Request $request, WikiSpace $space, string $slug, int $number)
    {
        $this->authorizeRead($request, $space);
        $page = $space->pages()->where('slug', $slug)->firstOrFail();
        $revision = $page->revisions()->where('number', $number)->with('user')->firstOrFail();

        return view('wiki.revision', $this->layout($request, $space, $page) + [
            'page' => $page, 'revision' => $revision, 'html' => (new Renderer($request->user(), $space))->html($revision->body),
        ]);
    }

    public function compare(Request $request, WikiSpace $space, string $slug)
    {
        $this->authorizeRead($request, $space);
        $page = $space->pages()->where('slug', $slug)->firstOrFail();
        $to = (int) $request->query('to', $page->revision);
        $from = (int) $request->query('from', max(1, $to - 1));
        $a = $page->revisions()->where('number', min($from, $to))->with('user')->firstOrFail();
        $b = $page->revisions()->where('number', max($from, $to))->with('user')->firstOrFail();
        $rows = Diff::lines(($a->title)."\n\n".$a->body_text, ($b->title)."\n\n".$b->body_text);

        return view('wiki.compare', $this->layout($request, $space, $page) + ['page' => $page, 'a' => $a, 'b' => $b, 'rows' => $rows,
            'numbers' => $page->revisions()->pluck('number')]);
    }

    public function restore(Request $request, WikiSpace $space, string $slug, int $number)
    {
        $this->authorizeWrite($request, $space);
        $page = $space->pages()->where('slug', $slug)->firstOrFail();
        $old = $page->revisions()->where('number', $number)->firstOrFail();
        $new = $this->pages->restore($page, $old, $request->user());

        return redirect()->to($page->url())->with('status', __('wiki.restored', ['n' => $old->number, 'new' => $new->number]));
    }

    public function pdf(Request $request, WikiSpace $space, string $slug)
    {
        $this->authorizeRead($request, $space);
        $page = $space->pages()->where('slug', $slug)->with('author')->firstOrFail();
        $html = (new Renderer($request->user(), $space))->html($page->body);
        // dompdf cannot fetch signed-in URLs: put the wiki's own images in the file.
        $html = preg_replace_callback('~src="/wiki/files/(\d+)"~', function ($m) use ($space) {
            $file = WikiFile::where('space_id', $space->id)->find($m[1]);

            return $file && $file->isImage() && Storage::disk('local')->exists($file->path)
                ? 'src="data:'.$file->mime.';base64,'.base64_encode(Storage::disk('local')->get($file->path)).'"' : 'src=""';
        }, $html);
        Audit::log('export.wiki_pdf', $page, ['revision' => $page->revision]);

        return Pdf::loadView('pdf.wiki', ['page' => $page, 'space' => $space, 'html' => $html, 'logo' => BrandController::logoDataUri()])
            ->setPaper('a4')->download((Slug::make($page->title) ?: 'page').'.pdf');
    }

    public function comment(Request $request, WikiSpace $space, string $slug)
    {
        $this->authorizeRead($request, $space);
        abort_if($request->user()->hasRole('auditor'), 403);
        $page = $space->pages()->where('slug', $slug)->firstOrFail();
        $data = $request->validate(['body' => 'required|string|max:10000']);
        $comment = $page->comments()->create(['user_id' => $request->user()->id, 'body' => $data['body']]);

        $mentioned = $this->readers($space)->filter(fn (User $u) => $u->id !== $request->user()->id && mb_stripos($data['body'], '@'.$u->name) !== false);
        Notification::send($mentioned, new Mentioned($comment, $request->user()));

        return redirect()->to($page->url().'#comments');
    }

    /** Upload an image or file from the editor or the page. */
    public function upload(Request $request, WikiSpace $space)
    {
        $this->authorizeWrite($request, $space);
        $request->validate(['file' => 'required|file|max:'.config('portal.attachments.max_kb').'|extensions:'.implode(',', config('portal.attachments.extensions')), 'page_id' => 'nullable|integer']);
        $upload = $request->file('file');
        $page = $request->input('page_id') ? $space->pages()->find($request->input('page_id')) : null;
        $file = WikiFile::create([
            'space_id' => $space->id, 'page_id' => $page?->id, 'user_id' => $request->user()->id,
            'path' => $upload->store('wiki/'.$space->id, 'local'), 'name' => Str::limit($upload->getClientOriginalName(), 250, ''),
            'mime' => $upload->getMimeType(), 'size' => $upload->getSize(),
        ]);

        if ($request->expectsJson()) {
            return response()->json(['id' => $file->id, 'src' => '/wiki/files/'.$file->id, 'name' => $file->name, 'image' => $file->isImage()]);
        }

        return back()->with('status', __('ui.saved'));
    }

    public function file(Request $request, WikiFile $file)
    {
        $this->authorizeRead($request, $file->space);
        abort_unless(Storage::disk('local')->exists($file->path), 404);
        $inline = $file->isImage() || ($request->boolean('inline') && $file->mime === 'application/pdf');

        return Storage::disk('local')->response($file->path, $file->name, [
            'Content-Type' => $file->mime ?: 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self' data:; style-src 'unsafe-inline'",
            'Cache-Control' => 'private, max-age=86400',
        ], $inline ? 'inline' : 'attachment');
    }

    public function deleteFile(Request $request, WikiFile $file)
    {
        $this->authorizeWrite($request, $file->space);
        $file->delete();

        return back()->with('status', __('ui.saved'));
    }

    /** Titles for the "link to a page" picker in the editor. */
    public function titles(Request $request)
    {
        $q = trim((string) $request->query('q'));
        $spaces = Access::readable($request->user());

        return response()->json(WikiPage::whereIn('space_id', $spaces->pluck('id')->all() ?: [0])
            ->when($q !== '', fn ($w) => $w->where('title', 'like', '%'.$q.'%'))
            ->with('space.project')->orderBy('title')->limit(20)->get()
            ->map(fn (WikiPage $p) => ['title' => $p->title, 'space' => $p->space->label(), 'url' => '/wiki/'.$p->space->key.'/'.$p->slug]));
    }

    // ── Helpers ───────────────────────────────────────────────────────────

    private function layout(Request $request, WikiSpace $space, ?WikiPage $current = null): array
    {
        $user = $request->user();
        $pages = $space->pages()->orderBy('position')->get(['id', 'parent_id', 'title', 'slug', 'position']);

        return [
            'space' => $space->loadMissing('project'),
            'tree' => $this->tree($pages),
            'current' => $current,
            'canWrite' => Access::canWrite($space, $user),
            'canManage' => Access::canManage($space, $user),
            'people' => $this->readers($space)->pluck('name')->values(),
        ];
    }

    private function tree(Collection $pages, ?int $parent = null, int $depth = 0): array
    {
        if ($depth > 15) {
            return [];
        }

        return $pages->where('parent_id', $parent)->sortBy('position')->map(fn (WikiPage $p) => [
            'id' => $p->id, 'title' => $p->title, 'slug' => $p->slug, 'children' => $this->tree($pages, $p->id, $depth + 1),
        ])->values()->all();
    }

    /** People who can read the space (for @mentions). */
    private function readers(WikiSpace $space): Collection
    {
        if ($space->project_id) {
            return $space->project->loadMissing('members')->people();
        }
        if ($space->visibility === 'company') {
            return User::where('is_active', true)->orderBy('name')->get();
        }

        return User::where('is_active', true)->orderBy('name')->get()->filter(fn (User $u) => Access::canRead($space, $u))->values();
    }

    /** Files uploaded while writing a new page belong to it once it is saved. */
    private function claimFiles(WikiSpace $space, WikiPage $page, Request $request): void
    {
        preg_match_all('~"/wiki/files/(\d+)"~', (string) json_encode($page->body), $m);
        if ($m[1]) {
            WikiFile::where('space_id', $space->id)->whereNull('page_id')->whereIn('id', $m[1])->update(['page_id' => $page->id]);
        }
    }

    private function excerpt(string $text, string $q): string
    {
        $text = preg_replace('/\s+/u', ' ', $text);
        $at = mb_strpos(Document::fold($text), Document::fold($q));
        if ($at === false) {
            return Str::limit($text, 180);
        }
        $start = max(0, $at - 70);

        return ($start > 0 ? '…' : '').mb_substr($text, $start, 180).(mb_strlen($text) > $start + 180 ? '…' : '');
    }

    private function authorizeRead(Request $request, WikiSpace $space): void
    {
        abort_unless(Access::canRead($space, $request->user()), 403);
    }

    private function authorizeWrite(Request $request, WikiSpace $space): void
    {
        abort_unless(Access::canWrite($space, $request->user()), 403);
    }
}
