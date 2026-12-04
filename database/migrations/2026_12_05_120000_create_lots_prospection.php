<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Lots de mails de prospection (30 contacts au plus) : chaque mail est rédigé
     * comme sur la fiche, puis déposé dans les brouillons de la boîte choisie.
     */
    public function up(): void
    {
        Schema::create('lots_prospection', function (Blueprint $table) {
            $table->id();
            $table->foreignId('categorie_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->foreignId('boite_email_id')->nullable()->constrained('boites_email')->nullOnDelete();
            $table->string('statut', 20)->default('preparation');
            $table->timestamps();
        });

        Schema::create('lots_prospection_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lot_prospection_id')->constrained('lots_prospection')->cascadeOnDelete();
            $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            $table->text('angle')->nullable();
            $table->string('statut', 20)->default('attente');
            $table->string('objet')->nullable();
            $table->string('erreur', 500)->nullable();
            $table->timestamp('traite_le')->nullable();
            $table->timestamps();
            $table->index(['contact_id', 'statut']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lots_prospection_contacts');
        Schema::dropIfExists('lots_prospection');
    }
};
