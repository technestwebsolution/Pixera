<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

final class IdentityLifecycleMail extends Mailable
{
    private readonly \SensitiveParameterValue $link;

    public function __construct(public readonly string $purpose, #[\SensitiveParameter] string $link)
    {
        $this->link = new \SensitiveParameterValue($link);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: match ($this->purpose) {
            'activation' => 'Activate your Pixera account','invitation' => 'Accept your Pixera agency invitation','password_reset' => 'Reset your Pixera password','email_verification' => 'Verify your Pixera email',default => throw new \InvalidArgumentException('Unsupported identity message.')
        });
    }

    public function content(): Content
    {
        return new Content(view: 'mail.identity-lifecycle', text: 'mail.identity-lifecycle-text', with: ['purpose' => $this->purpose, 'actionUrl' => $this->link->getValue()]);
    }

    public function __debugInfo(): array
    {
        return ['purpose' => $this->purpose, 'link' => '[REDACTED]'];
    }
}
