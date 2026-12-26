{{--
    Logo PIKAT di kepala panel dan halaman login. $gelap: varian putih untuk mode gelap (darkModeBrandLogo).
    Ikon hanya tampil saat menu samping diciutkan (public/css/pikat.css bagian Merek); salah satunya selalu tersembunyi.
--}}
@php($akhiran = ($gelap ?? false) ? '-putih' : '')
<span class="pikat-merek">
    <img class="pikat-merek-logo" src="{{ asset("brand/pikat-logo{$akhiran}.svg") }}" alt="PIKAT" width="355" height="100">
    <img class="pikat-merek-ikon" src="{{ asset("brand/pikat-ikon{$akhiran}.svg") }}" alt="PIKAT" width="100" height="100">
</span>
