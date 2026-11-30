<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('judul') - PIKAT</title>
    <link rel="icon" href="{{ asset('brand/favicon-64.png') }}">
    <link rel="stylesheet" href="{{ asset('css/pikat.css') }}">
</head>
<body class="pikat-galat">
    <main>
        <img src="{{ asset('brand/logo-smkn1katapang.png') }}" alt="Logo SMKN 1 Katapang">
        <h1>@yield('judul')</h1>
        <p>@yield('pesan')</p>
        <a href="{{ url('/') }}">Kembali ke halaman awal</a>
    </main>
</body>
</html>
