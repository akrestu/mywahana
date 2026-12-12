<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['inspeksi_kantor', 'inspeksi_tambang', 'inspeksi_workshop', 'inspeksi_mess'];

    /**
     * Approval PIC area sebelum re-inspeksi. Status menjadi string agar
     * bisa menampung menunggu_approval_pic dan revisi; data lama tetap.
     */
    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->string('status', 30)->default('menunggu_approval_pic')->change();
                $table->foreignId('pic_id')->nullable()->after('re_inspektor_id')->constrained('users')->nullOnDelete();
                $table->text('ttd_pic')->nullable();
                $table->timestamp('pic_approved_at')->nullable();
                $table->text('revisi_catatan')->nullable();
                $table->timestamp('revisi_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropConstrainedForeignId('pic_id');
                $table->dropColumn(['ttd_pic', 'pic_approved_at', 'revisi_catatan', 'revisi_at']);
            });
        }
    }
};
