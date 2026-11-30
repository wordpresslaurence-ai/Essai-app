<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un envoi fait à la main hors e-mail (brique 019) : message ou vocal sur WhatsApp,
 * Instagram, LinkedIn… Noté pour l'historique et pour le calcul des relances.
 */
class EnvoiManuel extends Model
{
    protected $table = 'envois_manuels';

    public const CANAUX = [
        'whatsapp' => 'WhatsApp',
        'instagram' => 'Instagram',
        'linkedin' => 'LinkedIn',
        'telegram' => 'Telegram',
        'autre' => 'Autre',
    ];

    protected $fillable = ['contact_id', 'canal', 'encart_id', 'vocal', 'texte', 'envoye_le'];

    protected function casts(): array
    {
        return ['vocal' => 'boolean', 'envoye_le' => 'datetime'];
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function encart(): BelongsTo
    {
        return $this->belongsTo(Encart::class);
    }

    public function libelleCanal(): string
    {
        return self::CANAUX[$this->canal] ?? ucfirst($this->canal);
    }

    /** Ex. « Vocal sur Instagram », « WhatsApp : Aura & Chakras ». */
    public function resume(): string
    {
        $quoi = $this->vocal ? 'Vocal sur '.$this->libelleCanal() : $this->libelleCanal();

        return $quoi.($this->encart ? ' : '.$this->encart->nom : '');
    }
}
