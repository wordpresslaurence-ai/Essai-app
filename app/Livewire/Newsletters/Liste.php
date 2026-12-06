<?php

namespace App\Livewire\Newsletters;

use App\Models\Contact;
use App\Models\Newsletter;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Les numéros de la newsletter, et la création d'un nouveau. */
#[Layout('layouts.app')]
class Liste extends Component
{
    public function nouvelle(): void
    {
        $n = Newsletter::create([
            'objet' => 'Newsletter de '.now()->locale('fr')->translatedFormat('F Y'),
            'apercu' => '',
            'blocs' => [
                ['type' => 'titre', 'texte' => 'Bonjour {prenom},'],
                ['type' => 'texte', 'texte' => ''],
            ],
        ]);

        $this->redirectRoute('newsletters.editer', $n, navigate: true);
    }

    public function dupliquer(int $id): void
    {
        $copie = Newsletter::findOrFail($id)->replicate(['statut', 'test_envoye_le']);
        $copie->objet .= ' (copie)';
        $copie->statut = Newsletter::BROUILLON;
        $copie->save();

        $this->redirectRoute('newsletters.editer', $copie, navigate: true);
    }

    public function supprimer(int $id): void
    {
        Newsletter::whereKey($id)->where('statut', Newsletter::BROUILLON)->delete();
    }

    public function render(): View
    {
        return view('livewire.newsletters.liste', [
            'newsletters' => Newsletter::latest('id')->get(),
            'abonnes' => Contact::abonnesNewsletter()->count(),
        ]);
    }
}
