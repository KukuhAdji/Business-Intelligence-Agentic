<?php

namespace App\Services;

use App\Mail\BookingCancelledMail;
use App\Mail\BookingConfirmationMail;
use App\Mail\PartnershipApprovalMail;
use App\Models\AgentAuditLog;
use App\Models\PartnershipInquiry;
use App\Models\Reservation;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class AgenticEmailService
{
    /**
     * Send 10-minute booking confirmation email to visitor immediately after booking creation.
     *
     * @return array{sent: bool, error: ?string, confirm_url: string}
     */
    public function sendBookingConfirmation(Reservation $reservation, string $plainToken): array
    {
        $startedAt = microtime(true);
        $confirmUrl = route('booking.confirm', ['token' => $plainToken]);
        $recipient = trim((string) $reservation->customer_email);

        if ($recipient === '') {
            return ['sent' => false, 'error' => 'Alamat email pengunjung kosong.', 'confirm_url' => $confirmUrl];
        }

        try {
            $reservation->loadMissing('table');
            Mail::to($recipient)->send(new BookingConfirmationMail($reservation, $confirmUrl));

            $reservation->update(['confirmation_email_sent_at' => now()]);

            $this->logEmailAudit(
                toolName: 'agentic_email_booking_confirmation',
                inputSummary: ['booking_code' => $reservation->booking_code, 'recipient' => $recipient],
                outputSummary: ['sent' => true, 'deadline_minutes' => 10],
                status: 'success',
                executionMs: (int) round((microtime(true) - $startedAt) * 1000),
            );

            return ['sent' => true, 'error' => null, 'confirm_url' => $confirmUrl];
        } catch (Throwable $e) {
            Log::warning('SMTP failed sending booking confirmation email', [
                'booking_code' => $reservation->booking_code,
                'recipient' => $recipient,
                'error' => $e->getMessage(),
            ]);

            $this->logEmailAudit(
                toolName: 'agentic_email_booking_confirmation',
                inputSummary: ['booking_code' => $reservation->booking_code, 'recipient' => $recipient],
                outputSummary: ['sent' => false, 'error' => mb_substr($e->getMessage(), 0, 280)],
                status: 'failed',
                executionMs: (int) round((microtime(true) - $startedAt) * 1000),
            );

            return ['sent' => false, 'error' => $e->getMessage(), 'confirm_url' => $confirmUrl];
        }
    }

    /**
     * Notify visitor via SMTP when Manager or Owner cancels a booking.
     *
     * @return array{sent: bool, error: ?string}
     */
    public function sendBookingCancelled(Reservation $reservation, string $reason): array
    {
        $recipient = trim((string) $reservation->customer_email);
        if ($recipient === '') {
            return ['sent' => false, 'error' => 'Alamat email pengunjung tidak tercatat.'];
        }

        $startedAt = microtime(true);

        try {
            $reservation->loadMissing('table');
            Mail::to($recipient)->send(new BookingCancelledMail($reservation, $reason));

            $this->logEmailAudit(
                toolName: 'agentic_email_booking_cancelled',
                inputSummary: ['booking_code' => $reservation->booking_code, 'recipient' => $recipient],
                outputSummary: ['sent' => true, 'reason' => $reason],
                status: 'success',
                executionMs: (int) round((microtime(true) - $startedAt) * 1000),
            );

            return ['sent' => true, 'error' => null];
        } catch (Throwable $e) {
            Log::warning('SMTP failed sending booking cancellation email', [
                'booking_code' => $reservation->booking_code,
                'recipient' => $recipient,
                'error' => $e->getMessage(),
            ]);

            return ['sent' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Send 2x24h partnership confirmation email after Owner approves a partnership proposal.
     *
     * @return array{sent: bool, error: ?string, confirm_url: string}
     */
    public function sendPartnershipApproval(
        PartnershipInquiry $inquiry,
        string $plainToken,
        ?Reservation $heldReservation = null,
    ): array {
        $startedAt = microtime(true);
        $confirmUrl = route('partnership.confirm', ['token' => $plainToken]);
        $recipient = trim((string) $inquiry->contact_email);

        if ($recipient === '') {
            return ['sent' => false, 'error' => 'Alamat email pengaju kerja sama kosong.', 'confirm_url' => $confirmUrl];
        }

        try {
            $heldReservation?->loadMissing('table');
            Mail::to($recipient)->send(new PartnershipApprovalMail($inquiry, $confirmUrl, $heldReservation));

            $inquiry->update(['approval_email_sent_at' => now()]);

            $this->logEmailAudit(
                toolName: 'agentic_email_partnership_approval',
                inputSummary: ['inquiry_code' => $inquiry->inquiry_code, 'recipient' => $recipient],
                outputSummary: ['sent' => true, 'deadline_hours' => 48],
                status: 'success',
                executionMs: (int) round((microtime(true) - $startedAt) * 1000),
            );

            return ['sent' => true, 'error' => null, 'confirm_url' => $confirmUrl];
        } catch (Throwable $e) {
            Log::warning('SMTP failed sending partnership approval email', [
                'inquiry_code' => $inquiry->inquiry_code,
                'recipient' => $recipient,
                'error' => $e->getMessage(),
            ]);

            $this->logEmailAudit(
                toolName: 'agentic_email_partnership_approval',
                inputSummary: ['inquiry_code' => $inquiry->inquiry_code, 'recipient' => $recipient],
                outputSummary: ['sent' => false, 'error' => mb_substr($e->getMessage(), 0, 280)],
                status: 'failed',
                executionMs: (int) round((microtime(true) - $startedAt) * 1000),
            );

            return ['sent' => false, 'error' => $e->getMessage(), 'confirm_url' => $confirmUrl];
        }
    }

    /**
     * @param  array<string, mixed>  $inputSummary
     * @param  array<string, mixed>  $outputSummary
     */
    private function logEmailAudit(
        string $toolName,
        array $inputSummary,
        array $outputSummary,
        string $status,
        int $executionMs,
    ): void {
        AgentAuditLog::create([
            'tool_name' => $toolName,
            'actor_type' => 'agent',
            'actor_id' => null,
            'tier' => 1,
            'input_summary' => $inputSummary,
            'output_summary' => $outputSummary,
            'status' => $status,
            'execution_ms' => max(1, $executionMs),
            'created_at' => now(),
        ]);
    }
}
