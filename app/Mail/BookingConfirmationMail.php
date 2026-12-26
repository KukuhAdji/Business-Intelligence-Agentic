<?php

namespace App\Mail;

use App\Models\Reservation;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class BookingConfirmationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly Reservation $reservation,
        public readonly string $confirmUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Konfirmasi Reservasi {$this->reservation->booking_code} (Batas 10 Menit) | BRISE Jember",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.booking-confirmation',
            with: [
                'reservation' => $this->reservation,
                'confirmUrl' => $this->confirmUrl,
                'deadlineWib' => $this->reservation->confirmation_expires_at
                    ?->timezone(config('app.timezone', 'Asia/Jakarta'))
                    ->translatedFormat('d M Y, H:i').' WIB',
            ],
        );
    }
}
