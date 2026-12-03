<?php

namespace App\Mail;

use App\Models\User;
use App\Support\MailBrand;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class DailyDigest extends Mailable
{
    public function __construct(public User $user, public array $digest)
    {
        $this->locale($user->locale ?: setting('default_locale', 'el'));
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('ui.mail.digest').': '.__('ui.digest.subject', ['count' => $this->digest['count']]));
    }

    public function content(): Content
    {
        return new Content(html: 'emails.digest', text: 'emails.plain', with: ['text' => $this->plainText(), 'brand' => app(MailBrand::class)->data()]);
    }

    /** Plain-text part built in PHP: Blade would collapse the blank lines. */
    private function plainText(): string
    {
        $lines = [__('ui.digest.intro'), ''];
        if ($this->digest['new_requests']->isNotEmpty()) {
            $lines[] = __('ui.digest.new_requests');
            foreach ($this->digest['new_requests'] as $p) {
                $lines[] = '- '.$p->key.' '.$p->title.' · '.route('projects.show', [$p, 'view' => 'request']);
            }
            $lines[] = '';
        }
        foreach (['overdue', 'blocked'] as $group) {
            if ($this->digest[$group]->isEmpty()) {
                continue;
            }
            $lines[] = __('ui.digest.'.$group);
            foreach ($this->digest[$group] as $t) {
                $lines[] = '- '.$t->code().' '.$t->title.($t->due_date ? ' ('.__('ui.digest.due', ['date' => local_date($t->due_date)]).')' : '').' · '.route('tasks.show', $t);
            }
            $lines[] = '';
        }
        if ($this->digest['no_next']->isNotEmpty()) {
            $lines[] = __('ui.digest.no_next');
            foreach ($this->digest['no_next'] as $p) {
                $lines[] = '- '.$p->key.' '.$p->title.' · '.route('projects.show', $p);
            }
            $lines[] = '';
        }
        $lines[] = url('/');
        $lines[] = '';
        $lines[] = '--';
        $lines[] = __('ui.mail.reason.digest');
        $lines[] = __('ui.mail.automatic', ['product' => config('app.product'), 'company' => setting('company.name')]);

        return implode("\n", $lines);
    }
}
