<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un contact d'un lot de prospection : son angle, et où en est son brouillon. */
class LigneLotProspection extends Model
{
    protected $table = 'lots_prospection_contacts';

    protected $fillable = ['lot_prospection_id', 'contact_id', 'position', 'angle', 'statut', 'objet', 'erreur', 'traite_le'];

    protected function casts(): array
    {
        return ['traite_le' => 'datetime'];
    }

    public function lot(): BelongsTo
    {
        return $this->belongsTo(LotProspection::class, 'lot_prospection_id');
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }
}
