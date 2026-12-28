<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Persetujuan Kerja Sama Bisnis {{ $inquiry->inquiry_code }}</title>
</head>
<body style="margin:0;padding:24px 12px;background-color:#F6F1E7;font-family:'Plus Jakarta Sans',Arial,Helvetica,sans-serif;color:#241A15;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:580px;margin:0 auto;background-color:#FFFDFA;border:1px solid #DFD5C6;border-radius:16px;overflow:hidden;">
        <tr>
            <td style="background-color:#6B1D23;padding:24px 28px;color:#FAF7F1;">
                <p style="margin:0;font-size:11px;letter-spacing:1.6px;text-transform:uppercase;color:#E7D8C3;">
                    BRISE Coffee &amp; Eatery Jember
                </p>
                <h1 style="margin:8px 0 0;font-size:22px;line-height:1.3;font-weight:700;color:#FAF7F1;">
                    Proposal Kerja Sama Bisnis Anda Disetujui
                </h1>
            </td>
        </tr>
        <tr>
            <td style="padding:26px 28px;font-size:14px;line-height:1.65;color:#241A15;">
                <p style="margin:0 0 14px;">Halo <strong>{{ $inquiry->contact_name }}</strong> ({{ $inquiry->organization_name }}),</p>
                <p style="margin:0 0 18px;">
                    Proposal kerja sama bisnis Anda kategori <strong>{{ $inquiry->partnershipTypeLabel() }}</strong> telah ditinjau dan disetujui oleh Pemilik BRISE Coffee &amp; Eatery Jember. Mohon tekan tombol konfirmasi di bawah dalam kurun waktu <strong>2x24 jam (48 jam)</strong> untuk mengonfirmasi kelanjutan kerja sama.
                </p>

                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color:#FAF7F1;border:1px solid #E5DAC9;border-radius:12px;padding:14px 18px;font-size:13px;margin-bottom:20px;">
                    <tr>
                        <td style="padding:6px 0;color:#6E6259;">Kode Pengajuan</td>
                        <td style="padding:6px 0;font-weight:700;color:#6B1D23;text-align:right;font-family:monospace;font-size:15px;">{{ $inquiry->inquiry_code }}</td>
                    </tr>
                    <tr>
                        <td style="padding:6px 0;color:#6E6259;">Kategori Kerja Sama</td>
                        <td style="padding:6px 0;font-weight:600;color:#241A15;text-align:right;">{{ $inquiry->partnershipTypeLabel() }}</td>
                    </tr>
                    <tr>
                        <td style="padding:6px 0;color:#6E6259;">Judul Proposal</td>
                        <td style="padding:6px 0;font-weight:600;color:#241A15;text-align:right;">{{ $inquiry->event_title }}</td>
                    </tr>
                    @if ($inquiry->budget_idr)
                        <tr>
                            <td style="padding:6px 0;color:#6E6259;">{{ $inquiry->budgetLabel() }}</td>
                            <td style="padding:6px 0;font-weight:600;color:#241A15;text-align:right;">Rp {{ number_format($inquiry->budget_idr, 0, ',', '.') }}</td>
                        </tr>
                    @endif
                    @if ($inquiry->businessParam('partnership_duration'))
                        <tr>
                            <td style="padding:6px 0;color:#6E6259;">Durasi / Periode</td>
                            <td style="padding:6px 0;font-weight:600;color:#241A15;text-align:right;">{{ $inquiry->businessParam('partnership_duration') }}</td>
                        </tr>
                    @endif
                    @if ($inquiry->requested_date)
                        <tr>
                            <td style="padding:6px 0;color:#6E6259;">Target Mulai</td>
                            <td style="padding:6px 0;font-weight:600;color:#241A15;text-align:right;">{{ $inquiry->requested_date->translatedFormat('d M Y') }}</td>
                        </tr>
                    @endif
                    @if ($heldReservation)
                        <tr>
                            <td style="padding:6px 0;color:#6E6259;">Jadwal Meeting / Area Tenant</td>
                            <td style="padding:6px 0;font-weight:600;color:#241A15;text-align:right;">
                                {{ $heldReservation->table?->code }} ({{ $heldReservation->table?->name }}) &middot; {{ $heldReservation->booking_code }}
                            </td>
                        </tr>
                        <tr>
                            <td style="padding:6px 0;color:#6E6259;">Waktu</td>
                            <td style="padding:6px 0;font-weight:600;color:#241A15;text-align:right;">
                                {{ $heldReservation->start_time->timezone(config('app.timezone', 'Asia/Jakarta'))->translatedFormat('d M Y, H:i') }} - {{ $heldReservation->end_time->timezone(config('app.timezone', 'Asia/Jakarta'))->format('H:i') }} WIB
                            </td>
                        </tr>
                    @endif
                    <tr>
                        <td style="padding:6px 0;color:#92400E;">Batas Konfirmasi (2x24 Jam)</td>
                        <td style="padding:6px 0;font-weight:700;color:#92400E;text-align:right;">{{ $deadlineWib }}</td>
                    </tr>
                </table>

                <p style="text-align:center;margin:24px 0;">
                    <a href="{{ $confirmUrl }}"
                       style="display:inline-block;background-color:#6B1D23;color:#FAF7F1;text-decoration:none;font-weight:700;font-size:14px;padding:14px 28px;border-radius:10px;">
                        Konfirmasi Kerja Sama Sekarang
                    </a>
                </p>

                <div style="background-color:#FFFBEB;border:1px solid #FDE68A;border-radius:10px;padding:12px 14px;font-size:12px;color:#92400E;margin-bottom:16px;">
                    <strong>Catatan Batas Waktu:</strong> Tautan konfirmasi berlaku selama 2x24 jam (hingga {{ $deadlineWib }}). Apabila melewati batas waktu tersebut tanpa konfirmasi, persetujuan kerja sama bisnis (dan reservasi area meeting/tenant sementara jika ada) akan berakhir otomatis.
                </div>

                <p style="margin:0;font-size:12px;color:#6E6259;">
                    Jika tombol tidak berfungsi, salin dan buka tautan berikut di browser Anda:<br>
                    <a href="{{ $confirmUrl }}" style="color:#6B1D23;word-break:break-all;">{{ $confirmUrl }}</a>
                </p>
            </td>
        </tr>
        <tr>
            <td style="background-color:#FAF7F1;border-top:1px solid #E5DAC9;padding:16px 28px;font-size:11px;color:#6E6259;text-align:center;">
                BRISE Agentic AI &middot; Jl. Kalimantan, Jember
            </td>
        </tr>
    </table>
</body>
</html>
