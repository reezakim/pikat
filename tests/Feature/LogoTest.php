<?php

use App\Enums\RoleName;
use App\Models\User;

/** Logo PIKAT dan favicon (P38). */

/** Semua src img dan href ikon yang menunjuk ke public/brand, tanpa host. */
function berkasMerek(string $html): array
{
    preg_match_all('~(?:src|href)="[^"]*/(brand/[^"?]+)"~', $html, $cocok);

    return array_values(array_unique($cocok[1]));
}

const IKON_SITUS = ['brand/favicon.ico', 'brand/favicon-32.png', 'brand/favicon-16.png', 'brand/apple-touch-icon.png'];

const LOGO_PIKAT = ['brand/pikat-logo.svg', 'brand/pikat-ikon.svg', 'brand/pikat-logo-putih.svg', 'brand/pikat-ikon-putih.svg'];

it('menampilkan logo PIKAT di atas form dan logo sekolah di kaki halaman login', function (string $alamat) {
    $html = $this->get($alamat)->assertOk()
        ->assertSeeInOrder(['brand/pikat-logo.svg', '<form', 'brand/logo-smkn1katapang.png', 'SMKN 1 Katapang</p>'], false)
        ->getContent();

    expect(berkasMerek($html))->toContain(...LOGO_PIKAT, ...IKON_SITUS);
})->with(['/siswa/login', '/admin/login']);

it('menampilkan logo PIKAT di dalam kedua panel', function (RoleName $role, string $alamat) {
    $html = $this->actingAs(User::factory()->role($role)->create())->get($alamat)->assertOk()->getContent();

    expect(berkasMerek($html))->toContain('brand/pikat-logo-putih.svg', 'brand/pikat-ikon-putih.svg', ...IKON_SITUS)
        ->not->toContain('brand/logo-smkn1katapang.png');
})->with([
    'siswa' => [RoleName::Student, '/siswa/katalog'],
    'toolman' => [RoleName::Toolman, '/admin/meja'],
]);

it('memakai alt PIKAT di setiap img logo', function () {
    preg_match_all('~<img[^>]*brand/pikat-[^>]*>~', $this->get('/siswa/login')->getContent(), $img);

    expect($img[0])->not->toBeEmpty()->each->toContain('alt="PIKAT"');
});

it('memakai logo dan favicon baru di halaman galat', function () {
    $html = $this->get('/alamat-yang-tidak-ada')->assertNotFound()->getContent();

    expect(berkasMerek($html))->toEqualCanonicalizing(['brand/pikat-logo.svg', ...IKON_SITUS]);
});

it('menyediakan setiap berkas merek yang dirujuk, dan favicon lama sudah tidak ada', function () {
    foreach ([...LOGO_PIKAT, ...IKON_SITUS] as $berkas) {
        expect(public_path($berkas))->toBeReadableFile();
    }

    expect(array_slice(getimagesize(public_path('brand/favicon-32.png')), 0, 2))->toBe([32, 32])
        ->and(array_slice(getimagesize(public_path('brand/favicon-16.png')), 0, 2))->toBe([16, 16])
        ->and(array_slice(getimagesize(public_path('brand/apple-touch-icon.png')), 0, 2))->toBe([180, 180])
        ->and(bin2hex(file_get_contents(public_path('brand/favicon.ico'), length: 4)))->toBe('00000100')
        ->and(file_exists(public_path('brand/favicon-64.png')))->toBeFalse();
});
