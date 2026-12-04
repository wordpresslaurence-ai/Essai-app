<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Lot de mails de prospection : jusqu'à 30 contacts du carnet filtré. Chaque
 * mail est rédigé comme sur la fiche (même assistant, angle propre au contact,
 * même offre pour tout le lot), puis déposé dans les brouillons. Rien n'est envoyé.
 */
class LotProspection extends Model
{
    protected $table = 'lots_prospection';

    public const TAILLE_MAX = 30;

    // Statuts du lot
    public const PREPARATION = 'preparation';

    public const EN_COURS = 'en_cours';

    public const TERMINE = 'termine';

    // Statuts d'une ligne
    public const ATTENTE = 'attente';

    public const FAIT = 'fait';

    public const ERREUR = 'erreur';

    /** Au-delà de ce nombre d'erreurs à la suite, le lot s'arrête (clé API, boîte…). */
    public const ERREURS_A_LA_SUITE = 3;

    protected $fillable = ['categorie_id', 'boite_email_id', 'statut'];

    public function lignes(): HasMany
    {
        return $this->hasMany(LigneLotProspection::class)->orderBy('position');
    }

    public function categorie(): BelongsTo
    {
        return $this->belongsTo(Categorie::class);
    }

    public function boite(): BelongsTo
    {
        return $this->belongsTo(BoiteEmail::class, 'boite_email_id');
    }

    /**
     * Crée un lot avec ces contacts (dans cet ordre), l'angle de chacun repris de
     * sa fiche, et la boîte du pôle de l'offre proposée par défaut.
     *
     * @param  list<int>  $contactIds
     */
    public static function creerPour(array $contactIds, ?int $categorieId = null): self
    {
        $categorie = $categorieId ? Categorie::find($categorieId) : null;
        $boites = BoiteEmail::actives()->get();
        $boite = $boites->firstWhere('pole_id', $categorie?->pole_id) ?? $boites->first();

        $lot = self::create([
            'categorie_id' => $categorie?->id,
            'boite_email_id' => $boite?->id,
            'statut' => self::PREPARATION,
        ]);

        $contacts = Contact::whereIn('id', $contactIds)->get()->keyBy('id');
        foreach (array_values($contactIds) as $position => $id) {
            if ($c = $contacts->get($id)) {
                $lot->lignes()->create(['contact_id' => $c->id, 'position' => $position, 'angle' => $c->angle_contact]);
            }
        }

        return $lot;
    }

    public function prochaineLigne(): ?LigneLotProspection
    {
        return $this->lignes()->where('statut', self::ATTENTE)->with('contact')->first();
    }
}
