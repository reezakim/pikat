<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Survei evaluasi PIKAT (P33), menggantikan formulir Tally. Respons Tally lama diimpor dengan sumber "tally".
 *
 * Akun demo dipakai bersama, jadi user_id hanya menunjuk akun yang dipakai mencoba, bukan orangnya. Identitas
 * responden diisi sendiri. IP dan user agent tidak disimpan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('survey_responses', function (Blueprint $table) {
            $table->id();
            $table->string('sumber', 10);
            $table->string('peran_akun', 10)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->jsonb('identitas');
            $table->jsonb('jawaban');
            $table->decimal('skor_sus', 5, 2)->nullable();
            $table->unsignedSmallInteger('nps')->nullable();
            $table->string('perangkat', 10)->nullable();
            $table->string('hasil_uji', 10)->nullable();
            $table->unsignedSmallInteger('misi_selesai')->nullable();
            $table->unsignedSmallInteger('misi_total')->nullable();
            $table->string('versi_aplikasi', 40)->nullable();
            // Submission ID Tally: impor tidak memasukkan respons yang sama dua kali.
            $table->string('tally_submission_id', 64)->nullable()->unique();
            $table->timestamp('created_at')->index();

            $table->index(['sumber', 'created_at']);
        });

        DB::statement("ALTER TABLE survey_responses ADD CONSTRAINT survey_responses_sumber_check CHECK (sumber IN ('demo', 'sekolah', 'tally'))");
        DB::statement("ALTER TABLE survey_responses ADD CONSTRAINT survey_responses_peran_check CHECK (peran_akun IS NULL OR peran_akun IN ('siswa', 'toolman', 'kaprog'))");
        DB::statement("ALTER TABLE survey_responses ADD CONSTRAINT survey_responses_perangkat_check CHECK (perangkat IS NULL OR perangkat IN ('hp', 'laptop', 'keduanya'))");
        DB::statement("ALTER TABLE survey_responses ADD CONSTRAINT survey_responses_hasil_check CHECK (hasil_uji IS NULL OR hasil_uji IN ('sendiri', 'bantuan', 'gagal'))");
        DB::statement('ALTER TABLE survey_responses ADD CONSTRAINT survey_responses_angka_check
            CHECK ((skor_sus IS NULL OR skor_sus BETWEEN 0 AND 100) AND (nps IS NULL OR nps <= 10) AND (misi_selesai IS NULL OR misi_total IS NULL OR misi_selesai <= misi_total))');
        DB::statement("ALTER TABLE survey_responses ADD CONSTRAINT survey_responses_tally_check CHECK ((sumber = 'tally') = (tally_submission_id IS NOT NULL))");
    }

    public function down(): void
    {
        Schema::dropIfExists('survey_responses');
    }
};
