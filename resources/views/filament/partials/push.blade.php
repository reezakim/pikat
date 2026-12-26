{{-- Skrip notifikasi HP (P48). Kunci publik memang untuk browser. Kunci privat tidak pernah keluar dari server. --}}
@php($langganan = app(\App\Services\LanggananPush::class)->milik(auth()->user(), \App\Support\Push::perangkat()))
<script
    src="{{ asset('js/pikat-push.js') }}?v={{ filemtime(public_path('js/pikat-push.js')) }}"
    data-kunci="{{ config('pikat.push.kunci_publik') }}"
    data-aktif="{{ $langganan === null ? '0' : '1' }}"
    data-sidik="{{ $langganan?->endpoint_hash }}"
    data-csrf="{{ csrf_token() }}"
    data-pengguna="{{ auth()->id() }}"
></script>
