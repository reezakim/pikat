<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Kategori > Tipe > Pabrikan > Model. Data lama tidak diubah: jenis tanpa type_id tetap memakai namanya. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('asset_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->string('name');
            // Nama yang dinormalkan, supaya unik tanpa beda huruf besar/kecil.
            $table->string('name_key');
            $table->boolean('is_technical')->default(true);
            $table->timestamps();

            $table->unique(['category_id', 'name_key']);
        });

        Schema::table('catalog_items', function (Blueprint $table) {
            // Nama turunan bisa lebih panjang dari 255 karakter.
            $table->text('name')->change();
            $table->foreignId('type_id')->nullable()->index()->constrained('asset_types')->restrictOnDelete();
            $table->string('model')->nullable();
            // Hanya terisi bila type_id terisi.
            $table->string('identity_key', 64)->nullable()->unique();
        });

        Schema::table('manufacturers', function (Blueprint $table) {
            // Kosong hanya untuk nama ganda dari data lama, supaya tidak ada yang digabung diam-diam.
            $table->string('name_key')->nullable()->unique();
        });

        $used = [];

        foreach (DB::table('manufacturers')->orderBy('id')->get(['id', 'name']) as $manufacturer) {
            $key = $this->key($manufacturer->name);

            if (! isset($used[$key])) {
                $used[$key] = true;
                DB::table('manufacturers')->where('id', $manufacturer->id)->update(['name_key' => $key]);
            }
        }
    }

    /** Salinan App\Support\Kunci saat migrasi ini dibuat, supaya hasilnya tidak ikut berubah bila kelas itu berubah. */
    private function key(string $name): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $name)));
    }

    public function down(): void
    {
        Schema::table('manufacturers', fn (Blueprint $table) => $table->dropColumn('name_key'));

        // Nama yang lebih panjang dari 255 karakter menghentikan rollback, tidak dipotong diam-diam.
        Schema::table('catalog_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('type_id');
            $table->dropColumn(['model', 'identity_key']);
            $table->string('name')->change();
        });

        Schema::dropIfExists('asset_types');
    }
};
