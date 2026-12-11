<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OfferLetterMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    /**
     * @param  array<int, string>  $ccEmails
     * @param  array<int, string>  $bccEmails
     * @param  array<int, array{name:string,mime:string,bytes:string}>  $extraAttachments
     */
    public function __construct(
        public readonly string $subjectLine,
        public readonly string $bodyText,
        public readonly string $pdfBytes,
        public readonly string $pdfFilename,
        public readonly array $ccEmails = [],
        public readonly array $bccEmails = [],
        public readonly array $extraAttachments = [],
    ) {}

    public function envelope(): Envelope
    {
        $cc = array_map(static fn(string $e): Address => new Address($e), $this->ccEmails);
        $bcc = array_map(static fn(string $e): Address => new Address($e), $this->bccEmails);

        return new Envelope(
            subject: $this->subjectLine,
            cc: $cc,
            bcc: $bcc,
        );
    }

    public function content(): Content
    {
        return new Content(
            htmlString: nl2br(e($this->bodyText)),
        );
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        $list = [
            Attachment::fromData(fn(): string => $this->pdfBytes, $this->pdfFilename)
                ->withMime('application/pdf'),
        ];

        foreach ($this->extraAttachments as $extra) {
            $list[] = Attachment::fromData(fn(): string => $extra['bytes'], $extra['name'])
                ->withMime($extra['mime'] ?: 'application/octet-stream');
        }

        return $list;
    }
}
