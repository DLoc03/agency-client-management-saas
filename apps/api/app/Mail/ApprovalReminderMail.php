<?php

namespace App\Mail;

use App\Models\ApprovalRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Client approval reminder (DEC-042 AP-2) — the first email Brewbase
 * sends to Portal clients. Rendered in the recipient's locale
 * (vi/en, falling back to en); $milestone is 'due' (one day before
 * the deadline) or 'overdue'.
 */
class ApprovalReminderMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly ApprovalRequest $approval,
        public readonly string $milestone,
        public readonly string $recipientName,
        public readonly string $portalUrl,
        public readonly string $mailLocale = 'en',
    ) {}

    public function envelope(): Envelope
    {
        $subject = trans(
            "mail.approval_reminder.{$this->milestone}.subject",
            ['title' => $this->approval->title],
            $this->mailLocale,
        );

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.approval-reminder');
    }
}
