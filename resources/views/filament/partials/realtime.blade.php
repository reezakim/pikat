{{-- Pendengar sinyal real time (public/js/pikat-realtime.js). Hanya untuk pengguna yang sudah login. --}}
<script
    src="{{ asset('js/pikat-realtime.js') }}?v={{ filemtime(public_path('js/pikat-realtime.js')) }}"
    data-kanal="{{ \App\Support\Realtime::kanal(auth()->id()) }}"
    data-event="{{ \App\Support\Realtime::EVENT }}"
></script>
