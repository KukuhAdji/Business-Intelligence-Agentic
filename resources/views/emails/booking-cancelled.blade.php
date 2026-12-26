<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Pembatalan Reservasi {{ $reservation->booking_code }}</title>
</head>
<body style="margin:0;padding:24px 12px;background-color:#F6F1E7;font-family:'Plus Jakarta Sans',Arial,Helvetica,sans-serif;color:#241A15;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:580px;margin:0 auto;background-color:#FFFDFA;border:1px solid #DFD5C6;border-radius:16px;overflow:hidden;">
        <tr>
            <td style="background-color:#241A15;padding:24px 28px;color:#FAF7F1;">
                <p style="margin:0;font-size:11px;letter-spacing:1.6px;text-transform:uppercase;color:#C9B294;">
                    BRISE Coffee &amp; Eatery Jember
                </p>
                <h1 style="margin:8px 0 0;font-size:21px;line-height:1.3;font-weight:700;color:#FAF7F1;">
                    Pemberitahuan Pembatalan Reservasi
                </h1>
            </td>
        </tr>
        <tr>
            <td style="padding:26px 28px;font-size:14px;line-height:1.65;color:#241A15;">
                <p style="margin:0 0 14px;">Halo <strong>{{ $reservation->customer_name }}</strong>,</p>
                <p style="margin:0 0 18px;">
                    Dengan berat hati kami sampaikan bahwa reservasi Anda dengan kode <strong style="font-family:monospace;color:#6B1D23;">{{ $reservation->booking_code }}</strong> dibatalkan oleh tim operasional BRISE.
                </p>

                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color:#FAF7F1;border:1px solid #E5DAC9;border-radius:12px;padding:14px 18px;font-size:13px;margin-bottom:18px;">
                    <tr>
                        <td style="padding:6px 0;color:#6E6259;">Kode Booking</td>
                        <td style="padding:6px 0;font-weight:700;color:#241A15;text-align:right;font-family:monospace;">{{ $reservation->booking_code }}</td>
                    </tr>
                    <tr>
                        <td style="padding:6px 0;color:#6E6259;">Jadwal Semula</td>
                        <td style="padding:6px 0;font-weight:600;color:#241A15;text-align:right;">
                            {{ $reservation->start_time->timezone(config('app.timezone', 'Asia/Jakarta'))->translatedFormat('d M Y, H:i') }} - {{ $reservation->end_time->timezone(config('app.timezone', 'Asia/Jakarta'))->format('H:i') }} WIB
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:6px 0;color:#9F1239;">Alasan Pembatalan</td>
                        <td style="padding:6px 0;font-weight:600;color:#9F1239;text-align:right;">{{ $reason }}</td>
                    </tr>
                </table>

                <p style="margin:0;font-size:13px;color:#6E6259;">
                    Anda dapat memilih jadwal atau ruangan lain kapan saja melalui halaman booking BRISE Coffee &amp; Eatery Jember.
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
