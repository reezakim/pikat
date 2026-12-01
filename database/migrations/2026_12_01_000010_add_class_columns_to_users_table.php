<?php

use App\Support\Kelas;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // class_name tetap sumbernya. Ketiga kolom ini hanya hasil bacanya.
        Schema::table('users', function (Blueprint $table) {
            $table->smallInteger('tingkat')->nullable();
            $table->string('jurusan')->nullable();
            $table->string('rombel')->nullable();
        });

        DB::table('users')->whereNotNull('class_name')->select(['id', 'class_name'])
            ->chunkById(500, function (Collection $users): void {
                foreach ($users as $user) {
                    $kelas = Kelas::baca($user->class_name);

                    if ($kelas !== null) {
                        DB::table('users')->where('id', $user->id)->update([
                            'tingkat' => $kelas->tingkat,
                            'jurusan' => $kelas->jurusan,
                            'rombel' => $kelas->rombel,
                        ]);
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['tingkat', 'jurusan', 'rombel']);
        });
    }
};
