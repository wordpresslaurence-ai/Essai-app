<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Newsletter (étape B) : les numéros rédigés dans le CRM (objet, phrase
     * d'aperçu, blocs), et l'identité commune (expéditeur, logo, photo, signature,
     * adresse, limite d'envois par jour).
     */
    public function up(): void
    {
        Schema::create('newsletters', function (Blueprint $table) {
            $table->id();
            $table->string('objet');
            $table->string('apercu')->nullable();
            $table->json('blocs')->nullable();
            $table->string('statut', 20)->default('brouillon');
            $table->timestamp('test_envoye_le')->nullable();
            $table->timestamps();
        });

        Schema::table('parametres', function (Blueprint $table) {
            $table->string('newsletter_expediteur')->nullable();
            $table->foreignId('newsletter_boite_id')->nullable();
            $table->string('newsletter_logo')->nullable();
            $table->string('newsletter_photo')->nullable();
            $table->text('newsletter_signature')->nullable();
            $table->string('newsletter_adresse')->nullable();
            $table->unsignedSmallInteger('newsletter_limite_jour')->default(70);
        });
    }

    public function down(): void
    {
        Schema::table('parametres', function (Blueprint $table) {
            $table->dropColumn(['newsletter_expediteur', 'newsletter_boite_id', 'newsletter_logo', 'newsletter_photo',
                'newsletter_signature', 'newsletter_adresse', 'newsletter_limite_jour']);
        });
        Schema::dropIfExists('newsletters');
    }
};
