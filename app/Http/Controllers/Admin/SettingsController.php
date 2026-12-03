<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Packs\PackException;
use App\Packs\PackLoader;
use App\Services\Audit;
use App\Services\EntraSync;
use App\Support\Favicon;
use App\Support\GraphToken;
use App\Support\Logo;
use App\Support\MailStatus;
use App\Support\Settings;
use App\Support\SystemCheck;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use InvalidArgumentException;
use Throwable;

class SettingsController extends Controller
{
    public function index(SystemCheck $system, Logo $logo, Favicon $favicon, MailStatus $mail, EntraSync $entra)
    {
        return view('admin.settings', [
            'brokenLink' => Audit::firstBrokenLink(),
            'system' => $system->report(),
            'logoUrl' => $logo->url(),
            'faviconUrl' => $favicon->url(),
            'mail' => $mail,
            'entra' => $entra,
            'entraMissing' => GraphToken::missing(),
        ]);
    }

    public function logo(Request $request, Logo $logo)
    {
        $request->validate(['logo' => 'required|file|max:'.Logo::MAX_KB]);

        try {
            $logo->store($request->file('logo'));
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['logo' => $e->getMessage()]);
        }
        Audit::log('settings.logo_changed', null, ['file' => $request->file('logo')->getClientOriginalName()]);

        return back()->with('status', __('admin.logo.saved'));
    }

    public function logoRemove(Logo $logo)
    {
        $logo->remove();
        Audit::log('settings.logo_removed');

        return back()->with('status', __('admin.logo.removed'));
    }

    public function favicon(Request $request, Favicon $favicon)
    {
        $request->validate(['favicon' => 'required|file|max:'.Favicon::MAX_KB]);

        try {
            $favicon->store($request->file('favicon'));
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['favicon' => $e->getMessage()]);
        }
        Audit::log('settings.favicon_changed', null, ['file' => $request->file('favicon')->getClientOriginalName()]);

        return back()->with('status', __('admin.favicon.saved'));
    }

    public function faviconRemove(Favicon $favicon)
    {
        $favicon->remove();
        Audit::log('settings.favicon_removed');

        return back()->with('status', __('admin.favicon.removed'));
    }

    public function mailToggle(Request $request, Settings $settings, MailStatus $mail)
    {
        $on = $request->boolean('enabled');
        if ($on && ! $mail->configured()) {
            return back()->withErrors(['mail' => __('admin.mail.missing', ['keys' => implode(', ', $mail->missing())])]);
        }
        $settings->set('mail', array_merge((array) $settings->get('mail', []), ['sending_enabled' => $on]));
        Audit::log($on ? 'mail.sending_enabled' : 'mail.sending_disabled', null, ['mailer' => $mail->mailer(), 'from' => $mail->from()]);

        return back()->with('status', __($on ? 'admin.mail.enabled' : 'admin.mail.disabled'));
    }

    /** Morning summary: on/off (sent Monday–Friday at the configured time). */
    public function digest(Request $request, Settings $settings)
    {
        $data = $request->validate(['enabled' => 'boolean', 'time' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/']]);
        $settings->set('digest', ['enabled' => $request->boolean('enabled'), 'time' => $data['time']]);
        Audit::log('settings.digest_changed', null, ['enabled' => $request->boolean('enabled'), 'time' => $data['time']]);

        return back()->with('status', __('ui.saved'));
    }

    /** Time tracking: on/off, lock after N days, longest timer. */
    public function time(Request $request, Settings $settings)
    {
        $data = $request->validate(['enabled' => 'boolean', 'lock_days' => 'required|integer|min:0|max:365', 'max_timer_hours' => 'required|integer|min:1|max:24']);
        $value = ['enabled' => $request->boolean('enabled'), 'lock_days' => (int) $data['lock_days'], 'max_timer_hours' => (int) $data['max_timer_hours']];
        $settings->set('time', $value);
        Audit::log('settings.time_changed', null, $value);

        return back()->with('status', __('ui.saved'));
    }

    /** Send a test message to the signed-in admin (works even while sending is switched off). */
    public function mailTest(Request $request, MailStatus $mail)
    {
        $to = $request->user()->email;
        if (! $mail->configured()) {
            return back()->withErrors(['mail' => __('admin.mail.missing', ['keys' => implode(', ', $mail->missing())])]);
        }
        if (! $to) {
            return back()->withErrors(['mail' => __('admin.mail.no_own_email')]);
        }

        try {
            Mail::raw(__('admin.mail.test_body', ['company' => setting('company.name'), 'url' => url('/'), 'date' => local_dt(now())]),
                fn ($m) => $m->to($to)->subject(__('admin.mail.test_subject', ['company' => setting('company.name')])));
        } catch (Throwable $e) {
            report($e);
            Audit::log('mail.test_failed', $request->user(), ['error' => mb_substr($e->getMessage(), 0, 300)]);

            return back()->withErrors(['mail' => $e->getMessage()]);
        }
        Audit::log('mail.test_sent', $request->user(), ['to' => $to, 'from' => $mail->from()]);

        return back()->with('status', __('admin.mail.test_ok', ['to' => $to]));
    }

    public function packUpload(Request $request, PackLoader $loader, SystemCheck $system)
    {
        $request->validate(['pack' => 'required|file|mimes:zip|max:51200']);
        if ($missing = $system->missingFor('zip')) {
            return back()->withErrors(['pack' => __('admin.system.missing', ['ext' => implode(', ', $missing)])]);
        }

        try {
            $summary = $loader->install($request->file('pack')->getRealPath());
        } catch (PackException $e) {
            return back()->withErrors($e->errors);
        }

        return back()->with('status', __('pack.installed', $summary));
    }
}
