<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * PIC area: pengguna yang menyetujui form inspeksi untuk satu area
     * (kantor, tambang, workshop, mess) di satu site. Satu area boleh
     * punya banyak PIC, dan satu pengguna boleh menjadi PIC banyak area.
     */
    public function up(): void
    {
        Schema::create('area_pics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('site', 50);
            $table->string('area', 20);
            $table->timestamps();

            $table->unique(['user_id', 'site', 'area']);
            $table->index(['site', 'area']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('area_pics');
    }
};
