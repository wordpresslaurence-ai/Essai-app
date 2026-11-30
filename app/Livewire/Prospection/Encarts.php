<?php

namespace App\Livewire\Prospection;

use App\Models\Encart;
use App\Models\Parametre;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Bibliothèque d'encarts (brique 019, « WhatsApp léger ») : des textes prêts avec
 * image et lien, envoyés à la main sur WhatsApp depuis une fiche ou « À relancer »,
 * et leurs liens d'entrée (WhatsApp, Telegram, QR code) pour une pub, une bio ou
 * un flyer. Le CRM n'envoie rien sur WhatsApp.
 */
#[Layout('layouts.app')]
class Encarts extends Component
{
    use WithFileUploads;

    /** null : aucun formulaire ouvert ; 0 : nouvel encart ; sinon l'encart modifié. */
    public ?int $editionId = null;

    public string $nom = '';

    public string $texte = '';

    public string $lienLibelle = '';

    public string $lienUrl = '';

    public string $messageEntree = '';

    /** @var \Livewire\Features\SupportFileUploads\TemporaryUploadedFile|null */
    public $image = null;

    public bool $retirerImage = false;

    public bool $voirArchives = false;

    public string $whatsappNumero = '';

    public function mount(): void
    {
        $this->whatsappNumero = (string) Parametre::instance()->whatsapp_numero;
    }

    public function enregistrerNumero(): void
    {
        $this->validate(['whatsappNumero' => ['nullable', 'string', 'max:32']]);

        $p = Parametre::instance();
        $p->update(['whatsapp_numero' => trim($this->whatsappNumero) ?: null]);

        if (filled($this->whatsappNumero) && $p->numeroWhatsappProfessionnel() === null) {
            $this->addError('whatsappNumero', 'Numéro non reconnu : écris-le avec l’indicatif, par ex. +32 470 12 34 56.');

            return;
        }

        session()->flash('message', 'Numéro WhatsApp enregistré.');
    }

    public function nouveau(): void
    {
        $this->resetFormulaire();
        $this->editionId = 0;
        $this->texte = "Bonjour {prenom},\n\n";
    }

    public function modifier(int $id): void
    {
        $encart = Encart::findOrFail($id);
        $this->resetFormulaire();
        $this->editionId = $encart->id;
        $this->nom = $encart->nom;
        $this->texte = $encart->texte;
        $this->lienLibelle = (string) $encart->lien_libelle;
        $this->lienUrl = (string) $encart->lien_url;
        $this->messageEntree = (string) $encart->message_entree;
    }

    public function annuler(): void
    {
        $this->resetFormulaire();
    }

    private function resetFormulaire(): void
    {
        $this->reset('editionId', 'nom', 'texte', 'lienLibelle', 'lienUrl', 'messageEntree', 'image', 'retirerImage');
        $this->resetErrorBag();
    }

    public function enregistrer(): void
    {
        $this->validate([
            'nom' => ['required', 'string', 'max:100'],
            'texte' => ['required', 'string', 'max:3000'],
            'lienUrl' => ['nullable', 'url:https', 'max:500'],
            'lienLibelle' => ['nullable', 'required_with:lienUrl', 'string', 'max:40'],
            'messageEntree' => ['nullable', 'string', 'max:200'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:5120'],
        ], [
            'lienUrl.url' => 'Le lien doit être une adresse complète qui commence par https://',
            'lienLibelle.required_with' => 'Donne un texte au bouton du lien (ex. « Voir le programme »).',
            'image.mimes' => 'Image JPG ou PNG uniquement.',
        ]);

        $encart = $this->editionId ? Encart::findOrFail($this->editionId) : new Encart;
        $encart->fill([
            'nom' => trim($this->nom),
            'texte' => rtrim($this->texte),
            'lien_libelle' => trim($this->lienLibelle) ?: null,
            'lien_url' => trim($this->lienUrl) ?: null,
            'message_entree' => trim($this->messageEntree) ?: null,
        ]);

        if (($this->image || $this->retirerImage) && filled($encart->image)) {
            Storage::disk('local')->delete($encart->image);
            $encart->image = null;
        }
        if ($this->image) {
            $encart->image = $this->image->store('encarts', 'local');
        }

        $encart->save();

        session()->flash('message', '« '.$encart->nom.' » est enregistré.');
        $this->resetFormulaire();
    }

    public function dupliquer(int $id): void
    {
        $source = Encart::findOrFail($id);
        $copie = $source->replicate(['code', 'archive_le', 'image']);
        $copie->nom = $source->nom.' (copie)';
        $copie->code = Encart::codeLibre($copie->nom);

        if (filled($source->image) && Storage::disk('local')->exists($source->image)) {
            $copie->image = 'encarts/'.\Illuminate\Support\Str::random(20).'.'.pathinfo($source->image, PATHINFO_EXTENSION);
            Storage::disk('local')->copy($source->image, $copie->image);
        }

        $copie->save();
        $this->modifier($copie->id);
    }

    public function archiver(int $id): void
    {
        Encart::whereKey($id)->update(['archive_le' => now()]);
    }

    public function restaurer(int $id): void
    {
        Encart::whereKey($id)->update(['archive_le' => null]);
    }

    public function render(): View
    {
        $p = Parametre::instance();

        return view('livewire.prospection.encarts', [
            'encarts' => Encart::query()
                ->when(! $this->voirArchives, fn ($q) => $q->actifs())
                ->withCount(['contactsArrives', 'envois'])
                ->orderByRaw('archive_le is not null')->orderBy('nom')
                ->get(),
            'archives' => Encart::whereNotNull('archive_le')->count(),
            'numeroOk' => $p->numeroWhatsappProfessionnel() !== null,
            'robot' => $p->telegram_robot,
            'encartEdite' => $this->editionId ? Encart::find($this->editionId) : null,
        ]);
    }
}
