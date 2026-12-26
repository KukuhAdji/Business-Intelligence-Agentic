<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Konfirmasi Reservasi {{ $reservation->booking_code }}</title>
</head>
<body style="margin:0;padding:24px 12px;background-color:#F6F1E7;font-family:'Plus Jakarta Sans',Arial,Helvetica,sans-serif;color:#241A15;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:580px;margin:0 auto;background-color:#FFFDFA;border:1px solid #DFD5C6;border-radius:16px;overflow:hidden;">
        <tr>
            <td style="background-color:#6B1D23;padding:24px 28px;color:#FAF7F1;">
                <p style="margin:0;font-size:11px;letter-spacing:1.6px;text-transform:uppercase;color:#E7D8C3;">
                    BRISE Coffee &amp; Eatery Jember
                </p>
                <h1 style="margin:8px 0 0;font-size:22px;line-height:1.3;font-weight:700;color:#FAF7F1;">
                    Konfirmasi Pemesanan Ruangan Anda
                </h1>
            </td>
        </tr>
        <tr>
            <td style="padding:26px 28px;font-size:14px;line-height:1.65;color:#241A15;">
                <p style="margin:0 0 14px;">Halo <strong>{{ $reservation->customer_name }}</strong>,</p>
                <p style="margin:0 0 18px;">
                    Ruangan yang Anda pilih tersedia dan telah dicatat oleh BRISE Agentic AI. Tekan tombol konfirmasi di bawah dalam waktu <strong>10 menit</strong> agar reservasi Anda aktif.
                </p>

                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color:#FAF7F1;border:1px solid #E5DAC9;border-radius:12px;padding:14px 18px;font-size:13px;margin-bottom:20px;">
                    <tr>
                        <td style="padding:6px 0;color:#6E6259;">Kode Booking</td>
                        <td style="padding:6px 0;font-weight:700;color:#6B1D23;text-align:right;font-family:monospace;font-size:15px;">{{ $reservation->booking_code }}</td>
                    </tr>
                    <tr>
                        <td style="padding:6px 0;color:#6E6259;">Ruang / Meja</td>
                        <td style="padding:6px 0;font-weight:600;color:#241A15;text-align:right;">{{ $reservation->table?->code }} ({{ $reservation->table?->name }})</td>
                    </tr>
                    <tr>
                        <td style="padding:6px 0;color:#6E6259;">Jadwal</td>
                        <td style="padding:6px 0;font-weight:600;color:#241A15;text-align:right;">
                            {{ $reservation->start_time->timezone(config('app.timezone', 'Asia/Jakarta'))->translatedFormat('d M Y, H:i') }} - {{ $reservation->end_time->timezone(config('app.timezone', 'Asia/Jakarta'))->format('H:i') }} WIB
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:6px 0;color:#6E6259;">Jumlah Tamu</td>
                        <td style="padding:6px 0;font-weight:600;color:#241A15;text-align:right;">{{ $reservation->party_size }} orang{{ $reservation->is_vip ? ' (VIP)' : '' }}</td>
                    </tr>
                    <tr>
                        <td style="padding:6px 0;color:#92400E;">Batas Konfirmasi (10 Menit)</td>
                        <td style="padding:6px 0;font-weight:700;color:#92400E;text-align:right;">{{ $deadlineWib }}</td>
                    </tr>
                </table>

                @if (! empty($reservation->preselected_menus))
                    <div style="background-color:#FAF7F1;border:1px solid #E5DAC9;border-radius:10px;padding:12px 16px;margin-bottom:20px;font-size:13px;">
                        <p style="margin:0 0 6px;font-weight:700;color:#241A15;">Menu Pendamping Terlampir:</p>
                        @foreach ($reservation->preselected_menus as $pm)
                            <p style="margin:2px 0;color:#241A15;">- {{ $pm['qty'] ?? 1 }}x {{ $pm['name'] ?? ($pm['sku'] ?? 'Menu') }}</p>
                        @endforeach
                    </div>
                @endif

                <p style="text-align:center;margin:24px 0;">
                    <a href="{{ $confirmUrl }}"
                       style="display:inline-block;background-color:#6B1D23;color:#FAF7F1;text-decoration:none;font-weight:700;font-size:14px;padding:14px 28px;border-radius:10px;">
                        Konfirmasi Reservasi Sekarang
                    </a>
                </p>

                <div style="background-color:#FFFBEB;border:1px solid #FDE68A;border-radius:10px;padding:12px 14px;font-size:12px;color:#92400E;margin-bottom:16px;">
                    <strong>Penting:</strong> Apabila Anda tidak menekan tombol konfirmasi dalam kurun waktu 10 menit (hingga {{ $deadlineWib }}), BRISE Agentic AI akan otomatis menghapus pemesanan ini dari sistem.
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
