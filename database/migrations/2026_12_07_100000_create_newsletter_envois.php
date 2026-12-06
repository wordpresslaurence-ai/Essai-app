<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Newsletter (étape C) : un envoi par destinataire, préparé d'avance, puis
     * parti un à un dans la limite d'envois par jour de la boîte.
     */
    public function up(): void
    {
        Schema::create('newsletter_envois', function (Blueprint $table) {
            $table->id();
            $table->foreignId('newsletter_id')->constrained('newsletters')->cascadeOnDelete();
            $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $table->string('email');
            $table->string('statut', 20)->default('attente');
            $table->string('erreur', 300)->nullable();
            $table->timestamp('envoye_le')->nullable()->index();
            $table->timestamps();
            $table->unique(['newsletter_id', 'contact_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('newsletter_envois');
    }
};
