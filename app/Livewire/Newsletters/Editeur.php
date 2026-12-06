<?php

namespace App\Livewire\Newsletters;

use App\Models\BoiteEmail;
use App\Models\Contact;
use App\Models\Newsletter;
use App\Models\Parametre;
use App\Services\Newsletter\EnvoiSmtp;
use App\Services\Newsletter\ImagesNewsletter;
use App\Services\Newsletter\RenduNewsletter;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;
use Throwable;

/**
 * Écrire une newsletter : objet, phrase d'aperçu, blocs (titre, texte, image,
 * bouton, séparateur), aperçu fidèle, et envoi test à soi-même.
 */
#[Layout('layouts.app')]
class Editeur extends Component
{
    use WithFileUploads;

    public Newsletter $newsletter;

    public string $objet = '';

    public string $apercu = '';

    /** @var list<array<string, string>> */
    public array $blocs = [];

    /** @var array<int, mixed> Images téléversées, par numéro de bloc. */
    public array $televersements = [];

    public string $adresseTest = '';

    public ?string $messageTest = null;

    public ?string $erreurTest = null;

    public function mount(Newsletter $newsletter): void
    {
        $this->newsletter = $newsletter;
        $this->objet = $newsletter->objet;
        $this->apercu = (string) $newsletter->apercu;
        $this->blocs = $newsletter->blocsPropres();
        $boite = BoiteEmail::find(Parametre::instance()->newsletter_boite_id);
        $this->adresseTest = (string) ($boite?->email ?? '');
    }

    /** Ajoute « https:// » à un lien saisi sans (www.homeharmony.be → https://www.homeharmony.be). */
    public function updatedBlocs($valeur, $cle): void
    {
        if (str_ends_with((string) $cle, '.url') && is_string($valeur)) {
            $url = trim($valeur);
            if ($url !== '' && ! preg_match('#^https?://#i', $url) && preg_match('#^[\w-]+(\.[\w-]+)+(/\S*)?$#u', $url)) {
                data_set($this->blocs, $cle, 'https://'.$url);
            }
        }
    }

    public function ajouterBloc(string $type): void
    {
        if (isset(Newsletter::TYPES_BLOCS[$type])) {
            $this->blocs[] = ['type' => $type, 'texte' => '', 'url' => '', 'image' => '', 'alt' => '', 'taille' => 'pleine'];
        }
    }

    public function deplacer(int $i, int $sens): void
    {
        $j = $i + $sens;
        if (isset($this->blocs[$i], $this->blocs[$j])) {
            [$this->blocs[$i], $this->blocs[$j]] = [$this->blocs[$j], $this->blocs[$i]];
        }
    }

    public function supprimerBloc(int $i): void
    {
        unset($this->blocs[$i], $this->televersements[$i]);
        $this->blocs = array_values($this->blocs);
        $this->televersements = [];
    }

    public function updatedTeleversements($valeur, $cle): void
    {
        $this->validate(['televersements.'.$cle => ['image', 'mimes:png,jpg,jpeg,gif', 'max:8192']], [
            'televersements.*.mimes' => 'Image PNG, JPG ou GIF uniquement.',
        ]);
        if (isset($this->blocs[(int) $cle]) && $valeur) {
            $this->blocs[(int) $cle]['image'] = ImagesNewsletter::enregistrer($valeur);
            unset($this->televersements[$cle]);
        }
    }

    public function enregistrer(): void
    {
        // Une newsletter en cours d'envoi ou envoyée ne change plus (les mails déjà partis non plus).
        if (! $this->newsletter->fresh()->estBrouillon()) {
            return;
        }

        $this->validate([
            'objet' => ['required', 'string', 'max:200'],
            'apercu' => ['nullable', 'string', 'max:250'],
            'blocs.*.url' => ['nullable', 'url:https,http', 'max:500'],
        ], [
            'objet.required' => 'Donne un objet à la newsletter.',
            'objet.max' => 'L’objet est trop long (200 caractères au plus).',
            'apercu.max' => 'La phrase d’aperçu est trop longue (250 caractères au plus).',
            'blocs.*.url.url' => 'Un lien doit être une adresse complète qui commence par https:// (ex. https://www.homeharmony.be/…).',
        ]);

        $this->newsletter->update([
            'objet' => trim($this->objet),
            'apercu' => trim($this->apercu),
            'blocs' => array_values($this->blocs),
        ]);
    }

    /** Enregistre (si c'est encore un brouillon), puis ouvre la page d'envoi. */
    public function allerEnvoi(): void
    {
        $this->enregistrer();
        $this->redirectRoute('newsletters.envoi', $this->newsletter, navigate: true);
    }

    /** Envoie la newsletter à soi-même pour la voir dans une vraie messagerie. */
    public function envoyerTest(): void
    {
        $this->reset('messageTest', 'erreurTest');
        $this->enregistrer();
        $this->validate(['adresseTest' => ['required', 'email']], ['adresseTest.required' => 'Indique l’adresse où recevoir le test.']);

        $p = Parametre::instance();
        $boite = BoiteEmail::find($p->newsletter_boite_id);
        if (! $boite) {
            $this->erreurTest = 'Choisis d’abord la boîte d’envoi dans les réglages de la newsletter.';

            return;
        }

        $exemple = $this->contactExemple();
        $rendu = app(RenduNewsletter::class);
        $n = $this->newsletter->fresh();

        try {
            app(EnvoiSmtp::class)->envoyer($boite, (string) ($p->newsletter_expediteur ?: 'Laurence'), $this->adresseTest,
                '[TEST] '.$n->objet, $rendu->html($n, $exemple), $rendu->texte($n, $exemple));
            $this->newsletter->update(['test_envoye_le' => now()]);
            $this->messageTest = 'Test envoyé à '.$this->adresseTest.'. Regarde aussi s’il n’est pas arrivé dans les indésirables.';
        } catch (Throwable $e) {
            $this->erreurTest = $e->getMessage();
        }
    }

    /** Contact fictif pour l'aperçu et le test (« Bonjour Marie »). */
    private function contactExemple(): Contact
    {
        return new Contact(['prenom' => 'Marie', 'nom' => 'Exemple']);
    }

    public function render(): View
    {
        $brouillon = $this->newsletter->replicate();
        $brouillon->objet = $this->objet;
        $brouillon->apercu = $this->apercu;
        $brouillon->blocs = array_values($this->blocs);

        return view('livewire.newsletters.editeur', [
            'html' => app(RenduNewsletter::class)->html($brouillon, $this->contactExemple()),
            'types' => Newsletter::TYPES_BLOCS,
            'identiteManquante' => blank(Parametre::instance()->newsletter_boite_id),
        ]);
    }
}
