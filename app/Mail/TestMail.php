<?php

namespace App\Mail;

use App\Models\User;
use App\Support\MailBrand;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Admin → Settings → "Test email": the same frame as every other email, so what you see is what people get. */
class TestMail extends Mailable
{
    public function __construct(public User $user, public string $sender)
    {
        $this->locale($user->preferredLocale());
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('ui.mail.test').': '.__('ui.mail.test_title'));
    }

    public function content(): Content
    {
        $brand = app(MailBrand::class)->data();
        $mail = [
            'eyebrow' => __('ui.mail.test'),
            'title' => __('ui.mail.test_title'),
            'intro' => __('ui.mail.test_intro', ['product' => $brand['product'], 'company' => $brand['company']]),
            'facts' => [
                ['label' => __('ui.mail.facts.sender'), 'value' => $this->sender, 'strong' => true],
                ['label' => __('ui.mail.facts.address'), 'value' => url('/')],
                ['label' => __('ui.mail.facts.time'), 'value' => local_dt(now())],
            ],
            'url' => url('/'),
            'button' => __('ui.mail.open_app', ['product' => $brand['product']]),
            'reason' => __('ui.mail.reason.test'),
        ];
        $text = implode("\n", [$mail['title'], '', $mail['intro'], '', $this->sender, url('/'), local_dt(now()), '', '--', $mail['reason']]);

        return new Content(html: 'emails.notification', text: 'emails.plain', with: ['brand' => $brand, 'mail' => $mail, 'text' => $text]);
    }
}
