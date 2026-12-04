<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Adresse e-mail invalide : repérée par un avis de non-remise (synchronisation)
     * ou par un domaine inexistant (import CSV). Visible dans l'Assistant jusqu'au « Vu ».
     */
    public function up(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->timestamp('email_invalide_le')->nullable();
            $table->string('email_invalide_raison')->nullable();
            $table->timestamp('email_invalide_vue_le')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->dropColumn(['email_invalide_le', 'email_invalide_raison', 'email_invalide_vue_le']);
        });
    }
};
