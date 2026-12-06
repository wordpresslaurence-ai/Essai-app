<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** La newsletter pour un destinataire : en attente, envoyée, écartée ou en erreur. */
class NewsletterEnvoi extends Model
{
    protected $table = 'newsletter_envois';

    public const ATTENTE = 'attente';

    public const ENVOYE = 'envoye';

    public const ERREUR = 'erreur';

    /** Plus destinataire au moment de l'envoi (désinscrit entre-temps, adresse invalide…). */
    public const ECARTE = 'ecarte';

    protected $fillable = ['newsletter_id', 'contact_id', 'email', 'statut', 'erreur', 'envoye_le'];

    protected function casts(): array
    {
        return ['envoye_le' => 'datetime'];
    }

    public function newsletter(): BelongsTo
    {
        return $this->belongsTo(Newsletter::class);
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }
}
