@php
$intro = $resetByOwner
    ? 'Kata sandi akun GeCe Sablon Anda baru saja diatur ulang oleh Owner.'
    : 'Kata sandi akun GeCe Sablon Anda baru saja diubah.';
@endphp
@if ($role === 'owner')
{{ $intro }} Jika ini bukan Anda, segera atur ulang kata sandi lewat Lupa Kata Sandi dan periksa keamanan email Anda.
@elseif ($role === 'admin')
{{ $intro }} Jika ini bukan Anda, segera atur ulang kata sandi lewat Lupa Kata Sandi, atau hubungi Owner untuk mengatur ulang kata sandi.
@else
{{ $intro }} Jika ini bukan Anda, segera atur ulang kata sandi lewat menu Lupa Kata Sandi di aplikasi; semua perangkat akan dikeluarkan. Jika Anda tidak bisa masuk, hubungi workshop lewat kontak di aplikasi.
@endif
