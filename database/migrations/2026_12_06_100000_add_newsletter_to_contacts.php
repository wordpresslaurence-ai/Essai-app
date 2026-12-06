<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Newsletter (étape A) : abonnement avec sa date et sa source, désinscription
     * propre à la newsletter (distincte de « Ne plus contacter »), et adresse
     * secrète qui reçoit les inscriptions du formulaire du site.
     */
    public function up(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->timestamp('newsletter_inscrit_le')->nullable()->index();
            $table->string('newsletter_source')->nullable();
            $table->timestamp('newsletter_desinscrit_le')->nullable();
        });

        Schema::table('parametres', function (Blueprint $table) {
            $table->string('newsletter_jeton', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('parametres', fn (Blueprint $table) => $table->dropColumn('newsletter_jeton'));
        Schema::table('contacts', function (Blueprint $table) {
            $table->dropIndex(['newsletter_inscrit_le']);
            $table->dropColumn(['newsletter_inscrit_le', 'newsletter_source', 'newsletter_desinscrit_le']);
        });
    }
};
