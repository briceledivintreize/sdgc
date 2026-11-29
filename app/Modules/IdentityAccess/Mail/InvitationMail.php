<?php

declare(strict_types=1);

namespace App\Modules\IdentityAccess\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** E-mail d'invitation (règle R14). Envoyé par la file, après validation de la transaction. */
final class InvitationMail extends Mailable implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly string $invitationUrl,
        public readonly string $establishmentName,
        public readonly string $roleName,
        public readonly string $inviterName,
        public readonly string $expiresAt,
    ) {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Invitation à rejoindre l’équipe de {$this->establishmentName}");
    }

    public function content(): Content
    {
        return new Content(text: 'mail.invitation');
    }
}
