<?php

namespace App\Mail;

use App\Models\CmsForm;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class FormSubmissionMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    /**
     * @param  array<string, string>  $rows  label => submitted value
     */
    public function __construct(public CmsForm $form, public array $rows, public ?string $replyToEmail = null) {}

    public function envelope(): Envelope
    {
        $replyTo = $this->replyToEmail && filter_var($this->replyToEmail, FILTER_VALIDATE_EMAIL) !== false
            ? [new Address($this->replyToEmail)]
            : [];

        return new Envelope(
            replyTo: $replyTo,
            subject: __('Nuevo mensaje: :form', ['form' => $this->form->name]),
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.form-submission');
    }
}
