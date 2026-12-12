<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pekerja yang diobservasi dan approval atasannya. Berjalan berdampingan
     * dengan konfirmasi penanggung jawab; data lama dibiarkan kosong.
     */
    public function up(): void
    {
        Schema::table('observasi_keselamatan', function (Blueprint $table) {
            $table->foreignId('pekerja_id')->nullable()->after('penanggung_jawab_id')->constrained('users')->nullOnDelete();
            $table->foreignId('atasan_id')->nullable()->after('pekerja_id')->constrained('users')->nullOnDelete();
            $table->string('atasan_status', 20)->nullable();
            $table->text('atasan_signature')->nullable();
            $table->timestamp('atasan_disetujui_at')->nullable();
            $table->text('atasan_tolak_alasan')->nullable();
            $table->timestamp('atasan_ditolak_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('observasi_keselamatan', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pekerja_id');
            $table->dropConstrainedForeignId('atasan_id');
            $table->dropColumn(['atasan_status', 'atasan_signature', 'atasan_disetujui_at', 'atasan_tolak_alasan', 'atasan_ditolak_at']);
        });
    }
};
