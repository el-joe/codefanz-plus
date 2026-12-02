<?php

namespace App\Mail;

use App\Models\WatchedProject;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * New Mostaql projects for the recipients on Mostaql watch → Settings, in the language chosen there (Arabic mails
 * render right-to-left). Each project shows its link, budget, keyword matches and, when the AI analysed it, the
 * verdict, summary, suggested bid and the proposal draft to copy.
 */
class NewWatchedProjects extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /**
     * @param  Collection<int, WatchedProject>  $projects
     */
    public function __construct(public Collection $projects, public bool $isTest = false) {}

    public function envelope(): Envelope
    {
        $first = $this->projects->first();
        $subject = $this->projects->count() === 1
            ? __('New Mostaql project: :title', ['title' => mb_strimwidth((string) $first?->title, 0, 90, '…')])
            : __(':count new Mostaql projects', ['count' => $this->projects->count()]);

        return new Envelope(subject: ($this->isTest ? '['.__('Test').'] ' : '').$subject);
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.project-watch.new-projects',
            text: 'mail.project-watch.new-projects-text',
            with: [
                'projects' => $this->projects,
                'isTest' => $this->isTest,
                'dir' => app()->getLocale() === 'ar' ? 'rtl' : 'ltr',
            ],
        );
    }
}
