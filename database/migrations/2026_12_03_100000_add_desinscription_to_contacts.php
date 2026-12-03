<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Lien de désinscription au bas des mails de prospection et de relance :
     * jeton personnel, date de la désinscription, et date où Laurence l'a vue.
     */
    public function up(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->string('desinscription_jeton', 40)->nullable()->unique();
            $table->timestamp('desinscrit_le')->nullable();
            $table->timestamp('desinscription_vue_le')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->dropUnique(['desinscription_jeton']);
            $table->dropColumn(['desinscription_jeton', 'desinscrit_le', 'desinscription_vue_le']);
        });
    }
};
