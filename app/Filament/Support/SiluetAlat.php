<?php

namespace App\Filament\Support;

use Illuminate\Support\Str;

/**
 * Gambar pengganti foto: siluet alat, seperti bayangan alat yang dicat di papan bengkel.
 * Alat yang belum punya siluet menampilkan namanya, supaya tidak ada dua barang berbeda dengan gambar yang sama.
 */
final class SiluetAlat
{
    private const LATAR = '#DCEAF5';

    private const ISI = '#064E77';

    /** Kata di nama tipe => siluet. Diperiksa berurutan, jadi yang lebih khusus ditulis dulu. */
    private const KATA = [
        'meja' => 'meja', 'kursi' => 'kursi', 'rak server' => 'rak-server',
        'ip camera' => 'ip-camera', 'kamera cctv' => 'cctv', 'ip phone' => 'ip-phone',
        // Bukan "power supply": Power Supply CCTV adalah adaptor, bentuknya lain.
        'psu' => 'psu',
        'usb-lan' => 'usb-lan', 'usb to lan' => 'usb-lan',
        'rj45' => 'konektor', 'connector bnc' => null,
        'lan tester' => 'tester', 'multitester' => 'multitester',
        'tang crimping' => 'crimping', 'wire stripper' => 'stripper', 'tang' => 'tang',
        'obeng' => 'obeng',
        'access point' => 'ap', 'router' => 'router', 'switch' => 'switch', 'ont' => 'router',
        'laptop' => 'laptop', 'tablet' => 'tablet', 'pc desktop' => 'pc', 'pc rakitan' => 'pc', 'monitor' => 'monitor', 'printer' => 'printer',
        'keyboard' => 'keyboard', 'mouse' => 'mouse',
        'kabel' => 'kabel',
    ];

    /** Digambar di kanvas 160 x 120. Bagian penting berada di 120 x 120 tengah, karena di daftar gambarnya dipotong persegi. {b} = warna latar. */
    private const BENTUK = [
        'router' => '<path d="M46 26h6v36h-6zM77 20h6v42h-6zM108 26h6v36h-6z"/><rect x="30" y="60" width="100" height="32" rx="5"/><g fill="{b}"><rect x="38" y="70" width="12" height="12"/><rect x="54" y="70" width="12" height="12"/><rect x="70" y="70" width="12" height="12"/><rect x="86" y="70" width="12" height="12"/><circle cx="112" cy="76" r="3"/><circle cx="121" cy="76" r="3"/></g>',
        'switch' => '<rect x="24" y="44" width="112" height="34" rx="4"/><g fill="{b}"><path d="M32 54h10v14H32zM45 54h10v14H45zM58 54h10v14H58zM71 54h10v14H71zM84 54h10v14H84zM97 54h10v14H97z"/><circle cx="118" cy="56" r="2.5"/><circle cx="127" cy="56" r="2.5"/><circle cx="118" cy="66" r="2.5"/><circle cx="127" cy="66" r="2.5"/></g>',
        'ap' => '<circle cx="80" cy="60" r="40"/><circle cx="80" cy="60" r="27" fill="none" stroke="{b}" stroke-width="3"/><circle cx="80" cy="60" r="5" fill="{b}"/>',
        'multitester' => '<rect x="54" y="14" width="52" height="92" rx="7"/><rect x="61" y="22" width="38" height="24" rx="2" fill="{b}"/><circle cx="80" cy="66" r="13" fill="{b}"/><path d="M78 55h4v12h-4z"/><g fill="{b}"><circle cx="68" cy="94" r="4"/><circle cx="80" cy="94" r="4"/><circle cx="92" cy="94" r="4"/></g><path d="M68 94c-4 24-34 14-34-12V46M92 94c4 24 34 14 34-12V46" fill="none" stroke="{i}" stroke-width="4"/><path d="M31 22h6v26h-6zM123 22h6v26h-6z"/>',
        'crimping' => '<path d="M58 12h44l4 30-14 12H68L54 42z"/><path d="M66 20h28v9H66z" fill="{b}"/><path d="M68 50c-4 18-20 30-24 58h13c4-22 18-34 23-50zM92 50c4 18 20 30 24 58h-13c-4-22-18-34-23-50z"/><circle cx="80" cy="50" r="5" fill="{b}"/>',
        'tang' => '<path d="M76 10c-14 8-16 24-10 38l8 8c-6 18-24 30-28 54h13c4-20 18-32 21-50 3 18 17 30 21 50h13c-4-24-22-36-28-54l8-8c6-14 4-30-10-38v28h-8z"/><circle cx="80" cy="54" r="5" fill="{b}"/>',
        'obeng' => '<path d="M71 12c0-4 18-4 18 0l3 34-6 8H74l-6-8zM77 54h6v44l3 10H74l3-10z"/>',
        'tester' => '<rect x="42" y="18" width="42" height="84" rx="5"/><rect x="94" y="38" width="26" height="54" rx="5"/><g fill="{b}"><rect x="54" y="25" width="18" height="12"/><circle cx="54" cy="48" r="3"/><circle cx="54" cy="58" r="3"/><circle cx="54" cy="68" r="3"/><circle cx="54" cy="78" r="3"/><circle cx="102" cy="50" r="2.5"/><circle cx="102" cy="59" r="2.5"/><circle cx="102" cy="68" r="2.5"/><circle cx="102" cy="77" r="2.5"/><path d="M68 48h8v18h-8z"/></g>',
        'laptop' => '<path d="M42 24a5 5 0 0 1 5-5h66a5 5 0 0 1 5 5v52H42z"/><path d="M49 27h62v42H49z" fill="{b}"/><path d="M26 81h108l-5 12a5 5 0 0 1-5 3H36a5 5 0 0 1-5-3z"/>',
        'tablet' => '<rect x="48" y="12" width="64" height="96" rx="7"/><path d="M54 21h52v74H54z" fill="{b}"/><circle cx="80" cy="101.500" r="3" fill="{b}"/>',
        'monitor' => '<rect x="28" y="18" width="104" height="66" rx="4"/><path d="M35 25h90v48H35z" fill="{b}"/><path d="M72 84h16v12h16v7H56v-7h16z"/>',
        'pc' => '<rect x="26" y="32" width="68" height="46" rx="3"/><path d="M32 38h56v31H32z" fill="{b}"/><path d="M54 78h12v9h12v6H42v-6h12z"/><rect x="100" y="20" width="34" height="74" rx="3"/><g fill="{b}"><path d="M106 27h22v4h-22zM106 35h22v4h-22z"/><circle cx="117" cy="52" r="4"/></g>',
        'printer' => '<path d="M50 16h60v26H50z"/><path d="M28 46h104a4 4 0 0 1 4 4v34H24V50a4 4 0 0 1 4-4z"/><path d="M46 68h68v36H46z"/><path d="M53 74h54v24H53z" fill="{b}"/><circle cx="122" cy="56" r="3" fill="{b}"/>',
        'usb-lan' => '<path d="M22 50h22v20H22z"/><path d="M27 55h6v3h-6zM27 62h6v3h-6z" fill="{b}"/><path d="M44 57h26v6H44z"/><rect x="68" y="36" width="66" height="48" rx="6"/><path d="M106 48h20v24h-20z" fill="{b}"/>',
        'konektor' => '<path d="M50 22h60v52H98v32H62V74H50z"/><path d="M55 28h4v18h-4zM62 28h4v18h-4zM69 28h4v18h-4zM76 28h4v18h-4zM83 28h4v18h-4zM90 28h4v18h-4zM97 28h4v18h-4zM102.500 28h3v18h-3z" fill="{b}"/><path d="M68 56h24v26H68z" fill="{b}"/>',
        'stripper' => '<path d="M79 8v48H66C60 40 61 20 71 8zM81 8v48h13c6-16 5-36-5-48z"/><g fill="{b}"><circle cx="80" cy="19" r="2.500"/><circle cx="80" cy="28" r="3.500"/><circle cx="80" cy="39" r="4.500"/></g><path d="M70 56c-18 10-26 28-22 52h12c-3-20 4-32 18-42zM90 56c18 10 26 28 22 52h-12c3-20-4-32-18-42z"/><circle cx="80" cy="58" r="11"/><circle cx="80" cy="58" r="4" fill="{b}"/><path d="M62 84q18 12 36 0" fill="none" stroke="{i}" stroke-width="3"/>',
        'meja' => '<rect x="22" y="32" width="116" height="12" rx="2"/><path d="M29 44h9v54h-9zM122 44h9v54h-9zM82 44h40v32H82z"/><path d="M88 50h28v2H88zM96 60h12v4H96z" fill="{b}"/>',
        'kursi' => '<rect x="52" y="10" width="56" height="34" rx="6"/><path d="M58 44h7v18h-7zM95 44h7v18h-7z"/><rect x="45" y="60" width="70" height="12" rx="4"/><path d="M49 72h8v38h-8zM103 72h8v38h-8zM57 86h46v5H57z"/>',
        'rak-server' => '<rect x="48" y="8" width="64" height="100" rx="3"/><path d="M52 108h12v4H52zM96 108h12v4H96z"/><path d="M55 16h50v14H55zM55 35h50v14H55zM55 54h50v14H55zM55 73h50v28H55z" fill="{b}"/><path d="M60 21h24v4H60zM60 40h24v4H60zM60 59h24v4H60zM60 80h40v3H60zM60 86h40v3H60zM60 92h40v3H60z"/><circle cx="98" cy="23" r="2.500"/><circle cx="98" cy="42" r="2.500"/><circle cx="98" cy="61" r="2.500"/>',
        'ip-camera' => '<path d="M64 74h32l8 24H56z"/><rect x="46" y="96" width="68" height="11" rx="5"/><circle cx="80" cy="46" r="35"/><circle cx="80" cy="44" r="17" fill="{b}"/><circle cx="80" cy="44" r="9"/><circle cx="80" cy="70" r="2.500" fill="{b}"/>',
        'cctv' => '<path d="M22 24h94l6 10H22z"/><rect x="26" y="34" width="88" height="34" rx="4"/><circle cx="43" cy="51" r="11" fill="{b}"/><circle cx="43" cy="51" r="5"/><path d="M80 68h12v14h34v11H80z"/><rect x="124" y="66" width="13" height="42" rx="2"/>',
        'ip-phone' => '<path d="M64 26h64a8 8 0 0 1 8 8v60a8 8 0 0 1-8 8H64z"/><rect x="26" y="14" width="30" height="92" rx="12"/><path d="M56 48h8v24h-8z"/><path d="M36 38h10v44H36z" fill="{b}"/><path d="M74 36h52v20H74zM74 64h12v7H74zM94 64h12v7H94zM114 64h12v7h-12zM74 76h12v7H74zM94 76h12v7H94zM114 76h12v7h-12zM74 88h12v7H74zM94 88h12v7H94zM114 88h12v7h-12z" fill="{b}"/>',
        'psu' => '<rect x="24" y="18" width="112" height="84" rx="4"/><circle cx="68" cy="60" r="34" fill="{b}"/><circle cx="68" cy="60" r="9"/><g fill="none" stroke="{i}" stroke-width="4"><circle cx="68" cy="60" r="21"/><path d="M68 26v68M34 60h68"/></g><path d="M112 32h16v22h-16zM112 64h16v12h-16z" fill="{b}"/><path d="M116 37h3v5h-3zM121 37h3v5h-3zM118.500 45h3v5h-3zM119 67h2v6h-2z"/>',
        'keyboard' => '<rect x="20" y="36" width="120" height="50" rx="5"/><path d="M27 43h10v9H27zM41 43h10v9H41zM55 43h10v9H55zM69 43h10v9H69zM83 43h10v9H83zM97 43h10v9H97zM111 43h22v9h-22zM27 56h15v9H27zM46 56h10v9H46zM60 56h10v9H60zM74 56h10v9H74zM88 56h10v9H88zM102 56h10v9h-10zM116 56h17v9h-17zM27 69h10v10H27zM41 69h10v10H41zM55 69h50v10H55zM109 69h10v10h-10zM123 69h10v10h-10z" fill="{b}"/>',
        'mouse' => '<path d="M80 34C80 18 104 24 104 8" fill="none" stroke="{i}" stroke-width="4"/><rect x="52" y="30" width="56" height="80" rx="28"/><path d="M52 62h56v3H52zM78.500 30h3v32h-3z" fill="{b}"/><rect x="75" y="40" width="10" height="17" rx="5" fill="{b}"/><rect x="77.500" y="43" width="5" height="11" rx="2.500"/>',
        'kabel' => '<g fill="none" stroke="{i}" stroke-width="7"><circle cx="80" cy="56" r="36"/><circle cx="80" cy="56" r="25"/><path d="M80 92c14 0 20 8 44 8"/></g><path d="M118 93h14v14h-14z"/>',
    ];

    /** $nama: nama tipe atau kelompok, tanpa merek dan model (Ringkas::tipe). */
    public static function url(string $nama): string
    {
        $isi = self::BENTUK[self::kunci($nama) ?? ''] ?? null;
        $isi = $isi === null ? self::tulisan($nama) : str_replace(['{b}', '{i}'], [self::LATAR, self::ISI], $isi);

        return 'data:image/svg+xml;base64,'.base64_encode(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 160 120" width="160" height="120"><rect width="160" height="120" fill="'.self::LATAR.'"/><g fill="'.self::ISI.'">'.$isi.'</g></svg>',
        );
    }

    private static function kunci(string $nama): ?string
    {
        foreach (self::KATA as $kata => $bentuk) {
            if (preg_match('/\b'.preg_quote($kata, '/').'\b/i', $nama) === 1) {
                return $bentuk;
            }
        }

        return null;
    }

    /** Dua kata pertama tanpa keterangan dalam kurung, paling banyak 12 huruf per baris. */
    private static function tulisan(string $nama): string
    {
        $baris = Str::of(preg_replace('/\s*\(.*?\)/', '', $nama) ?: $nama)->explode(' ')->filter()->take(2)->map(fn (string $kata): string => Str::limit($kata, 11, '.'))->values();
        $awal = $baris->count() === 1 ? 67 : 56;

        return $baris->map(fn (string $kata, int $i): string => '<text x="80" y="'.($awal + $i * 24).'" text-anchor="middle" font-family="sans-serif" font-size="19" font-weight="700">'.e($kata).'</text>')->implode('');
    }
}
