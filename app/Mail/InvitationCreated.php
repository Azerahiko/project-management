<?php

namespace App\Mail;

use App\Models\Invitation;
use App\Support\Roles;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class InvitationCreated extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * Create a new message instance.
     */
    public function __construct(
        public Invitation $invitation,
        public string $token,
        public ?string $temporaryPassword = null,
    ) {}

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Undangan Bergabung ke '.config('app.name'),
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        $roleLabels = [
            Roles::ADMINISTRATOR => 'Administrator',
            Roles::PROJECT_MANAGER => 'Manajer Proyek',
            Roles::DEVELOPER => 'Developer',
            Roles::REVIEWER => 'Reviewer',
            Roles::CLIENT => 'Klien',
        ];

        $expiryHours = (int) config('activation.expiry_hours', 72);
        $expiresAt = $this->invitation->expires_at->copy()->timezone('Asia/Jakarta');
        $expiresAt->locale('id');

        return new Content(
            view: 'mail.invitation-created',
            text: 'mail.invitation-created-text',
            with: [
                'invitationUrl' => route('invitations.show', ['token' => $this->token]),
                'appName' => config('app.name'),
                'recipientName' => $this->invitation->name,
                'recipientEmail' => $this->invitation->email,
                'roleLabel' => $roleLabels[$this->invitation->role] ?? Roles::all()[$this->invitation->role] ?? $this->invitation->role,
                'expiryHours' => $expiryHours,
                'expiresAtFormatted' => $expiresAt->translatedFormat('d F Y, H:i').' WIB',
                'temporaryPassword' => $this->temporaryPassword,
            ],
        );
    }
}
