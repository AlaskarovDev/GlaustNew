<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** A buyer document as the user sends it from their own mailbox: their text, the document's PDF attached. */
class DocumentMail extends Mailable
{
    public function __construct(
        public string $mailSubject,
        public string $text,
        private string $pdf,
        private string $file,
        private string $fromEmail,
        private string $fromName,
        private array $copy = [],
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(from: new Address($this->fromEmail, $this->fromName), cc: $this->copy, subject: $this->mailSubject);
    }

    public function content(): Content
    {
        return new Content(htmlString: '<div style="font-family:Arial,sans-serif;font-size:14px;line-height:1.5;color:#1a1a1a">'.nl2br(e($this->text)).'</div>');
    }

    public function attachments(): array
    {
        return [Attachment::fromData(fn () => $this->pdf, $this->file)->withMime('application/pdf')];
    }
}
