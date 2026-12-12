<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Nombre de relances au plus : au-delà, le contact sort de « À relancer » (liste « Sans réponse »). */
    public function up(): void
    {
        Schema::table('parametres', function (Blueprint $table) {
            $table->unsignedSmallInteger('relance_max')->default(3);
        });
    }

    public function down(): void
    {
        Schema::table('parametres', fn (Blueprint $table) => $table->dropColumn('relance_max'));
    }
};
