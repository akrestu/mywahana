<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Akses admin kini sepenuhnya lewat peran (tabel roles); data admin_modules
 * sudah dipindahkan oleh migrate_admin_modules_to_roles. Rollback hanya
 * mengembalikan kolom (kosong), tidak isinya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('admin_modules');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->json('admin_modules')->nullable()->after('is_admin');
        });
    }
};
