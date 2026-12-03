<?php

namespace App\Notifications;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Support\MailBrand;
use App\Support\MailStatus;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * In-app notification, also emailed when the server is allowed to send mail. The in-app text is
 * built from a translation key at display time, so it follows the reader's language; the email is
 * written in the recipient's language (User::preferredLocale(), or the company default).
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

    /**
     * The email: label (subject and eyebrow), title, code, intro, facts, quote, button, reason.
     * Anything left out falls back to the in-app sentence.
     */
    protected function mail(object $notifiable): array
    {
        return [];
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

    /** Everything the email shows, in the current (recipient's) language. */
    public function mailData(object $notifiable): array
    {
        $sentence = __('ui.notifications.'.$this->kind(), $this->params());
        $mail = array_merge([
            'label' => __('ui.notifications.generic'),
            'title' => $sentence,
            'code' => null,
            'intro' => null,
            'facts' => [],
            'quote' => $this->details(),
            'button' => __('ui.notifications.open'),
            'reason' => null,
        ], $this->mail($notifiable));
        $mail['eyebrow'] ??= $mail['label'];
        $mail['url'] = $this->url();
        $mail['subject'] = mb_substr($mail['label'].': '.$mail['title'].($mail['code'] ? ' ('.$mail['code'].')' : ''), 0, 160);
        $mail['preheader'] = $mail['intro'] ?: $sentence;
        $mail['facts'] = array_values(array_filter($mail['facts'], fn ($f) => filled($f['value'] ?? null)));

        return $mail;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $brand = app(MailBrand::class)->data();
        $mail = $this->mailData($notifiable);

        return (new MailMessage)
            ->subject($mail['subject'])
            ->view(['emails.notification', 'emails.plain'], ['brand' => $brand, 'mail' => $mail, 'text' => $this->plainText($mail, $brand)]);
    }

    /** The text part, for programs that do not show HTML. */
    private function plainText(array $mail, array $brand): string
    {
        $lines = [$brand['company'].' · '.$brand['product'], '', mb_strtoupper($mail['eyebrow']), $mail['title']];
        if ($mail['intro']) {
            $lines[] = '';
            $lines[] = $mail['intro'];
        }
        if ($mail['quote']) {
            $lines[] = '';
            $lines[] = '"'.$mail['quote'].'"';
        }
        if ($mail['facts']) {
            $lines[] = '';
            foreach ($mail['facts'] as $f) {
                $lines[] = $f['label'].': '.$f['value'];
            }
        }
        array_push($lines, '', $mail['button'].': '.$mail['url'], '', '--');
        if ($mail['reason']) {
            $lines[] = $mail['reason'];
        }
        $lines[] = __('ui.mail.automatic', ['product' => $brand['product'], 'company' => $brand['company']]);

        return implode("\n", $lines);
    }

    // ── Shared facts ─────────────────────────────────────────────────────

    protected function fact(string $label, ?string $value, bool $strong = false): array
    {
        return ['label' => $label, 'value' => $value, 'strong' => $strong];
    }

    /** "NPD-2026-001 · Title" with the right label: request or project. */
    protected function projectFact(Project $project): array
    {
        return $this->fact(__($project->isRequest() ? 'ui.mail.facts.request' : 'ui.mail.facts.project'),
            $project->isRequest() ? $project->key.' · '.$project->title : $project->title);
    }

    protected function taskFacts(Task $task): array
    {
        return [
            $this->fact(__('ui.mail.facts.task'), $task->code(), true),
            $this->projectFact($task->project),
            $this->fact(__('ui.mail.facts.department'), $task->department?->label()),
            $this->fact(__('ui.mail.facts.assignee'), $task->assignee?->name),
            $this->fact(__('ui.mail.facts.due'), $task->due_date ? long_date($task->due_date) : null, true),
        ];
    }
}
