@php
$intro = $resetByOwner
    ? 'Kata sandi akun GeCe Sablon Anda baru saja diatur ulang oleh Owner.'
    : 'Kata sandi akun GeCe Sablon Anda baru saja diubah.';
@endphp
@if ($role === 'owner')
{{ $intro }} Jika ini bukan Anda, segera pakai "Lupa Kata Sandi" di layar masuk untuk membuat kata sandi baru dan periksa keamanan email Anda.
@elseif ($role === 'admin')
{{ $intro }} Jika ini bukan Anda, segera hubungi Owner untuk mengamankan akun Anda.
@else
{{ $intro }} Jika ini bukan Anda, segera pakai "Lupa Kata Sandi" di layar masuk untuk membuat kata sandi baru (semua perangkat otomatis keluar).
@endif
