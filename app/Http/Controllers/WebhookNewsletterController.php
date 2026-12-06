<?php

namespace App\Http\Controllers;

use App\Models\AdresseEmail;
use App\Models\Contact;
use App\Models\Parametre;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Reçoit les inscriptions à la newsletter envoyées par le formulaire du site
 * (Kadence, action « Webhook »). Pas de session : l'appel est authentifié par
 * le jeton secret présent dans l'adresse. Les noms de champs sont devinés
 * (e-mail, prénom, nom), quel que soit le libellé choisi dans le formulaire.
 */
class WebhookNewsletterController extends Controller
{
    public function __invoke(Request $request, string $jeton): JsonResponse
    {
        $attendu = (string) Parametre::instance()->newsletter_jeton;
        abort_unless($attendu !== '' && hash_equals($attendu, $jeton), 404);

        $champs = self::aplatir($request->all());
        [$email, $prenom, $nom] = self::lire($champs);

        if ($email === null) {
            return response()->json(['ok' => false, 'raison' => 'aucune adresse e-mail dans le formulaire'], 422);
        }

        $contact = Contact::whereRaw('LOWER(TRIM(email)) = ?', [$email])->first()
            ?? AdresseEmail::whereRaw('LOWER(TRIM(adresse)) = ?', [$email])->first()?->contact;

        if (! $contact) {
            $contact = Contact::create([
                'type' => Contact::TYPE_PERSONNE,
                'prenom' => $prenom,
                'nom' => $nom ?? ($prenom !== null ? '' : $email),
                'email' => $email,
                'origine' => 'newsletter',
                'origine_precision' => 'Formulaire du site',
            ]);
        } elseif (blank($contact->prenom) && $prenom !== null && $contact->estPersonne()) {
            $contact->update(['prenom' => $prenom]);
        }

        $contact->inscrireNewsletter('formulaire du site');

        return response()->json(['ok' => true]);
    }

    /**
     * Toutes les valeurs simples du formulaire, avec leur nom (les tableaux
     * imbriqués sont dépliés : « fields.0.value »…).
     *
     * @param  array<mixed>  $donnees
     * @return array<string, string>
     */
    public static function aplatir(array $donnees, string $prefixe = ''): array
    {
        $plat = [];
        foreach ($donnees as $cle => $valeur) {
            $nom = $prefixe === '' ? (string) $cle : $prefixe.'.'.$cle;
            if (is_array($valeur)) {
                // Format « { label: "Prénom", value: "Marie" } » : on garde le libellé comme nom.
                if (isset($valeur['value']) && is_scalar($valeur['value']) && isset($valeur['label']) && is_scalar($valeur['label'])) {
                    $plat[(string) $valeur['label']] = trim((string) $valeur['value']);
                } else {
                    $plat += self::aplatir($valeur, $nom);
                }
            } elseif (is_scalar($valeur)) {
                $plat[$nom] = trim((string) $valeur);
            }
        }

        return $plat;
    }

    /**
     * @param  array<string, string>  $champs
     * @return array{0: ?string, 1: ?string, 2: ?string} e-mail, prénom, nom
     */
    public static function lire(array $champs): array
    {
        $email = null;
        $prenom = null;
        $nom = null;

        foreach ($champs as $cle => $valeur) {
            if ($valeur === '') {
                continue;
            }
            $c = mb_strtolower(\Illuminate\Support\Str::ascii($cle));
            if ($email === null && filter_var($valeur, FILTER_VALIDATE_EMAIL)) {
                $email = mb_strtolower($valeur);
            } elseif ($prenom === null && preg_match('/prenom|first|firstname|given/', $c)) {
                $prenom = mb_substr($valeur, 0, 100);
            } elseif ($nom === null && preg_match('/(^|[^a-z])(nom|name|last|lastname|surname)([^a-z]|$)|nom_|_nom|lastname/', $c) && ! preg_match('/mail|form|post|page|site|user/', $c)) {
                $nom = mb_substr($valeur, 0, 150);
            }
        }

        // Un seul champ « Nom » avec le nom complet : le premier mot devient le prénom.
        if ($prenom === null && $nom !== null && str_contains($nom, ' ')) {
            [$prenom, $nom] = explode(' ', $nom, 2);
        }

        return [$email, $prenom, $nom !== null ? Contact::nomSansPrenom($prenom, $nom) : null];
    }
}
