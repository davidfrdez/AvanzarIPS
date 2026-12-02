<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Invitacion al portal de pacientes y responsables (Etapa 5): lleva solo el codigo y el enlace, sin datos clinicos. */
class InvitacionPortal extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly string $codigo, public readonly string $url)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Invitación al portal de Avanzar IPS');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.invitacion_portal');
    }

    public function attachments(): array
    {
        return [];
    }
}
