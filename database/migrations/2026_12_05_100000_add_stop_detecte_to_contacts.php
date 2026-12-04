<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Réponse « STOP » (ou « désinscrivez-moi ») repérée à la synchronisation, à confirmer. */
    public function up(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->timestamp('stop_detecte_le')->nullable();
            $table->string('stop_extrait')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->dropColumn(['stop_detecte_le', 'stop_extrait']);
        });
    }
};
