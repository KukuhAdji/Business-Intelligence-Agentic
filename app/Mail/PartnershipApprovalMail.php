<?php

namespace App\Mail;

use App\Models\PartnershipInquiry;
use App\Models\Reservation;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class PartnershipApprovalMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly PartnershipInquiry $inquiry,
        public readonly string $confirmUrl,
        public readonly ?Reservation $heldReservation = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Persetujuan Kerja Sama {$this->inquiry->inquiry_code} (Konfirmasi 2x24 Jam) | BRISE Jember",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.partnership-approval',
            with: [
                'inquiry' => $this->inquiry,
                'confirmUrl' => $this->confirmUrl,
                'heldReservation' => $this->heldReservation,
                'deadlineWib' => $this->inquiry->confirmation_expires_at
                    ?->timezone(config('app.timezone', 'Asia/Jakarta'))
                    ->translatedFormat('d M Y, H:i').' WIB',
            ],
        );
    }
}
