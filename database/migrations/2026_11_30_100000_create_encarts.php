<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * WhatsApp léger (brique 019), sans API :
     * - encarts : textes prêts (image, lien) à envoyer à la main, et leurs liens d'entrée ;
     * - envois_manuels : relances faites à la main (WhatsApp, vocal Instagram/LinkedIn…) ;
     * - contacts : accord WhatsApp, désinscription, encart par lequel le contact est arrivé ;
     * - parametres : le numéro WhatsApp Business de Laurence (liens d'entrée wa.me).
     */
    public function up(): void
    {
        Schema::create('encarts', function (Blueprint $table) {
            $table->id();
            $table->string('nom');
            $table->text('texte');
            $table->string('image')->nullable();
            $table->string('lien_libelle', 60)->nullable();
            $table->string('lien_url', 500)->nullable();
            $table->string('message_entree')->nullable();
            $table->string('code', 40)->unique();
            $table->timestamp('archive_le')->nullable();
            $table->timestamps();
        });

        Schema::create('envois_manuels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $table->string('canal', 20);
            $table->foreignId('encart_id')->nullable()->constrained('encarts')->nullOnDelete();
            $table->boolean('vocal')->default(false);
            $table->text('texte')->nullable();
            $table->timestamp('envoye_le')->index();
            $table->timestamps();
        });

        Schema::table('contacts', function (Blueprint $table) {
            $table->unsignedBigInteger('encart_entree_id')->nullable()->index();
            $table->string('whatsapp_accord_source')->nullable();
            $table->date('whatsapp_accord_le')->nullable();
            $table->timestamp('whatsapp_stop_le')->nullable();
        });

        Schema::table('parametres', function (Blueprint $table) {
            $table->string('whatsapp_numero', 32)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('parametres', fn (Blueprint $table) => $table->dropColumn('whatsapp_numero'));
        Schema::table('contacts', function (Blueprint $table) {
            $table->dropIndex(['encart_entree_id']);
            $table->dropColumn(['encart_entree_id', 'whatsapp_accord_source', 'whatsapp_accord_le', 'whatsapp_stop_le']);
        });
        Schema::dropIfExists('envois_manuels');
        Schema::dropIfExists('encarts');
    }
};
