<?php

namespace App\Providers;

use App\Mail\GraphTransport;
use App\Models\Attachment;
use App\Models\Comment;
use App\Models\Department;
use App\Models\Process;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Models\WikiPage;
use App\Models\WikiSpace;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use SocialiteProviders\Manager\SocialiteWasCalled;
use SocialiteProviders\Microsoft\MicrosoftExtendSocialite;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Settings::class);
    }

    public function boot(): void
    {
        // The wiki editor sends its document as JSON: spaces at the edges of a text run are content.
        TrimStrings::skipWhen(fn (Request $request) => $request->is('wiki/*') && $request->isJson());

        if (config('app.force_https')) {
            URL::forceScheme('https');
        }

        // Short, stable names in polymorphic columns (comments, attachments, audit subjects).
        Relation::enforceMorphMap([
            'user' => User::class,
            'department' => Department::class,
            'project' => Project::class,
            'task' => Task::class,
            'comment' => Comment::class,
            'attachment' => Attachment::class,
            'process' => Process::class,
            'wiki_space' => WikiSpace::class,
            'wiki_page' => WikiPage::class,
        ]);

        Event::listen(SocialiteWasCalled::class, [MicrosoftExtendSocialite::class, 'handle']);

        Mail::extend('graph', fn () => new GraphTransport(
            (string) config('services.microsoft.tenant'),
            (string) config('services.microsoft.client_id'),
            (string) config('services.microsoft.client_secret'),
        ));
    }
}
