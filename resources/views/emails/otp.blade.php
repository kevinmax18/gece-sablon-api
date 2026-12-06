@php
$actionLabel = $purpose === \App\Models\EmailOtp::PURPOSE_PASSWORD_RESET
    ? 'atur ulang kata sandi'
    : 'verifikasi email';
@endphp
Halo,

Berikut adalah kode verifikasi ({{ $actionLabel }}) akun GeCe Sablon Anda:

{{ $code }}

Kode ini berlaku selama 10 menit.
Jangan bagikan kode ini kepada siapa pun, termasuk pihak yang mengaku dari GeCe Sablon.

Jika Anda tidak merasa melakukan permintaan ini, abaikan email ini.
