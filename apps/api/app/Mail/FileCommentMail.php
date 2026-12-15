<?php

namespace App\Mail;

use App\Models\PortalComment;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Staff commented on a client-visible file version (DEC-042 AP-3).
 * Clients have no in-app inbox, so the other-side notification is
 * email, rendered in the recipient's locale (vi/en).
 */
class FileCommentMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly PortalComment $comment,
        public readonly string $recipientName,
        public readonly string $portalUrl,
        public readonly string $mailLocale = 'en',
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: trans(
            'mail.file_comment.subject',
            ['file' => $this->comment->file?->original_name],
            $this->mailLocale,
        ));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.file-comment');
    }
}
