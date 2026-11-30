<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Encart (brique 019) : un texte prêt, avec une image et un lien, que Laurence
 * envoie à la main sur WhatsApp, ou que le robot Telegram envoie quand quelqu'un
 * ouvre le lien d'entrée. Le CRM n'envoie jamais rien sur WhatsApp.
 */
class Encart extends Model
{
    /** Préfixe du paramètre « start » des liens d'entrée Telegram. */
    public const PREFIXE_TELEGRAM = 'e_';

    protected $fillable = ['nom', 'texte', 'image', 'lien_libelle', 'lien_url', 'message_entree', 'code', 'archive_le'];

    protected function casts(): array
    {
        return ['archive_le' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(function (Encart $encart) {
            $encart->code ??= self::codeLibre($encart->nom);
        });
    }

    /** Code court et unique, lisible dans les liens (lettres, chiffres, tirets). */
    public static function codeLibre(string $nom): string
    {
        $base = Str::limit(Str::slug($nom), 30, '') ?: 'encart';
        $code = $base;
        $n = 2;
        while (self::where('code', $code)->exists()) {
            $code = $base.'-'.$n++;
        }

        return $code;
    }

    public function scopeActifs(Builder $query): void
    {
        $query->whereNull('archive_le');
    }

    public function contactsArrives(): HasMany
    {
        return $this->hasMany(Contact::class, 'encart_entree_id');
    }

    public function envois(): HasMany
    {
        return $this->hasMany(EnvoiManuel::class);
    }

    /** Le texte prêt pour ce contact ({prenom} remplacé ; à défaut, « Bonjour, »). */
    public function textePour(?string $prenom): string
    {
        $prenom = trim((string) $prenom);

        // « Bonjour {prenom}, » sans prénom → « Bonjour, ».
        return $prenom !== ''
            ? str_replace('{prenom}', $prenom, (string) $this->texte)
            : (string) preg_replace('/[ \t]*\{prenom\}/u', '', (string) $this->texte);
    }

    /** Le texte complet à coller dans WhatsApp : le texte, puis le lien s'il n'y figure pas déjà. */
    public function texteWhatsapp(?string $prenom): string
    {
        $texte = $this->textePour($prenom);

        if (filled($this->lien_url) && ! str_contains($texte, (string) $this->lien_url)) {
            $texte .= "\n\n".(filled($this->lien_libelle) ? $this->lien_libelle.' : ' : '').$this->lien_url;
        }

        return $texte;
    }

    /** Lien d'entrée WhatsApp : ouvre une conversation avec Laurence, message déjà écrit. */
    public function lienEntreeWhatsapp(): ?string
    {
        $numero = Parametre::instance()->numeroWhatsappProfessionnel();
        if ($numero === null) {
            return null;
        }

        $message = filled($this->message_entree) ? $this->message_entree : 'Bonjour, je voudrais recevoir les informations sur « '.$this->nom.' ».';

        return 'https://wa.me/'.$numero.'?text='.rawurlencode($message);
    }

    /** Lien d'entrée Telegram : le robot envoie l'encart et crée le contact. */
    public function lienEntreeTelegram(): ?string
    {
        $robot = Parametre::instance()->telegram_robot;

        return filled($robot) ? 'https://t.me/'.$robot.'?start='.self::PREFIXE_TELEGRAM.$this->code : null;
    }

    public function urlImage(): ?string
    {
        return filled($this->image) ? route('encarts.image', $this).'?v='.$this->updated_at?->timestamp : null;
    }
}
