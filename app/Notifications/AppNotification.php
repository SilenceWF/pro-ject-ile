<?php

namespace App\Notifications;

use App\Models\User;
use App\Support\MailStatus;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * In-app notification, also emailed when the server is allowed to send mail. The text is
 * built from a translation key at display time, so it follows the reader's language.
 */
abstract class AppNotification extends Notification
{
    use Queueable;

    public function __construct(public bool $viaMail = true) {}

    /** Translation key under ui.notifications.* */
    abstract protected function kind(): string;

    /** Placeholders for the sentence (plain strings only). */
    abstract protected function params(): array;

    abstract protected function url(): string;

    protected function details(): ?string
    {
        return null;
    }

    public function via(object $notifiable): array
    {
        $channels = $notifiable instanceof AnonymousNotifiable ? [] : ['database'];
        $email = $notifiable instanceof User ? $notifiable->email : true;
        if ($this->viaMail && $email && app(MailStatus::class)->canSend()) {
            $channels[] = 'mail';
        }

        return $channels;
    }

    public function toArray(object $notifiable): array
    {
        return ['kind' => $this->kind(), 'params' => $this->params(), 'url' => $this->url(), 'details' => $this->details()];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $locale = $notifiable instanceof User ? ($notifiable->locale ?: setting('default_locale', 'el')) : setting('default_locale', 'el');
        $text = __('ui.notifications.'.$this->kind(), $this->params(), $locale);

        $mail = (new MailMessage)
            ->subject(mb_substr(strip_tags($text), 0, 150))
            ->greeting(setting('company.name', config('app.name')))
            ->line($text)
            ->action(__('ui.notifications.open', [], $locale), $this->url())
            ->salutation(' ');
        if ($details = $this->details()) {
            $mail->line($details);
        }

        return $mail;
    }
}
