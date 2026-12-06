<div x-data="{
        travail: false,
        pause: false,
        async boucle() {
            this.travail = true;
            this.pause = false;
            window.onbeforeunload = () => 'L’envoi de la newsletter est en cours.';
            try {
                while (!this.pause && await $wire.suivant()) { await new Promise((r) => setTimeout(r, 3000)); }
            } finally { this.travail = false; window.onbeforeunload = null; }
        },
    }">
    <a href="{{ route('newsletters.editer', $newsletter) }}" class="lb-muted" style="font-size:13px;text-decoration:none" wire:navigate>← Retour à la newsletter</a>

    <div class="mt-3">
        <div class="lb-eyebrow">Newsletter · {{ $newsletter->libelleStatut() }}</div>
        <h1 class="lb-h1">Envoyer « {{ $newsletter->objet }} »</h1>
    </div>

    @if ($newsletter->estBrouillon())
        {{-- Choix des destinataires --}}
        <div class="lb-card mt-4" style="padding:18px;max-width:760px">
            @unless ($testAJour)
                <div class="lb-alert mb-3" style="background:var(--gold-tint);color:var(--ink)">
                    Pense à t'envoyer un test de la dernière version avant l'envoi
                    (<a href="{{ route('newsletters.editer', $newsletter) }}" wire:navigate style="color:var(--accent);font-weight:600">retour à la newsletter</a>).
                </div>
            @endunless

            <div class="lb-label">Destinataires</div>
            <label class="flex items-center gap-2" style="font-size:14px;margin-top:8px">
                <input type="checkbox" wire:model.live="abonnes"> Abonnés à la newsletter ({{ $nbAbonnes }})
            </label>
            <label class="flex items-center gap-2" style="font-size:14px;margin-top:6px">
                <input type="checkbox" wire:model.live="participants"> Participants de mes sessions ({{ $nbParticipants }})
            </label>
            <p class="lb-muted" style="font-size:12px;margin-top:6px">
                Jamais : les personnes désinscrites de la newsletter, « Ne plus contacter », les adresses invalides et les fiches archivées.
                Une adresse présente dans les deux listes ne reçoit qu'un mail.
            </p>
            @error('destinataires') <div class="lb-error">{{ $message }}</div> @enderror

            <button type="button" wire:click="preparer" class="lb-btn lb-btn-primary" style="margin-top:12px" @disabled($nbPrevus === 0)
                    wire:confirm="Préparer l'envoi de « {{ $newsletter->objet }} » à {{ $nbPrevus }} personne(s) ? La newsletter ne pourra plus être modifiée (tu pourras la dupliquer).">
                Préparer l'envoi à {{ $nbPrevus }} personne(s)
            </button>
            <p class="lb-muted" style="font-size:12px;margin-top:6px">Rien ne part à cette étape : tu lances l'envoi juste après.</p>
        </div>
    @else
        {{-- Progression --}}
        <div class="flex flex-wrap items-center gap-2 mt-4">
            <span class="lb-pill">{{ $compteurs['total'] }} destinataire(s)</span>
            <span class="lb-pill" style="color:var(--mint-deep)">✓ {{ $compteurs['envoyes'] }} envoyé(s)</span>
            @if ($compteurs['attente'] > 0) <span class="lb-pill">{{ $compteurs['attente'] }} à envoyer</span> @endif
            @if ($compteurs['erreurs'] > 0) <span class="lb-pill" style="color:var(--terra)">{{ $compteurs['erreurs'] }} en erreur</span> @endif
            @if ($compteurs['ecartes'] > 0) <span class="lb-pill" style="color:var(--text-muted)">{{ $compteurs['ecartes'] }} écarté(s)</span> @endif
        </div>

        <div class="lb-card mt-4" style="padding:18px;max-width:760px">
            @if ($newsletter->statut === \App\Models\Newsletter::ENVOYEE && $compteurs['erreurs'] === 0)
                <div class="lb-alert lb-alert-success" style="margin:0">✓ Newsletter envoyée à {{ $compteurs['envoyes'] }} personne(s).</div>
            @else
                <p style="font-size:14px;margin:0">
                    Aujourd'hui : <b>{{ $quota }}</b> envoi(s) de newsletter encore possible(s) sur les 24 dernières heures
                    (limite réglée à {{ \App\Models\Parametre::instance()->newsletter_limite_jour ?: 70 }}).
                </p>

                <div class="flex flex-wrap items-center gap-3 mt-3">
                    @if ($compteurs['attente'] > 0 && $quota > 0)
                        <button type="button" class="lb-btn lb-btn-primary" x-show="!travail" x-on:click="boucle()">
                            ✉️ Envoyer ({{ min($quota, $compteurs['attente']) }} maintenant)
                        </button>
                    @endif
                    <span x-show="travail" x-cloak class="lb-muted" style="font-size:13px">⏳ Envoi en cours, un mail toutes les quelques secondes… garde cette page ouverte.</span>
                    <button type="button" x-show="travail" x-cloak x-on:click="pause = true" class="lb-btn lb-btn-ghost">Pause (après le mail en cours)</button>
                    @if ($compteurs['erreurs'] > 0)
                        <button type="button" x-show="!travail" wire:click="reessayer" class="lb-btn lb-btn-ghost">Réessayer les erreurs</button>
                    @endif
                </div>

                @if ($compteurs['attente'] > 0 && $quota === 0)
                    <div class="lb-alert mt-3" style="background:var(--gold-tint);color:var(--ink)">
                        Limite du jour atteinte. Reviens ici
                        @if ($reprise) à partir du <b>{{ $reprise->setTimezone('Europe/Brussels')->format('d/m à H:i') }}</b> @else demain @endif
                        et clique sur « Envoyer » pour la suite ({{ $compteurs['attente'] }} restant(s)).
                    </div>
                @endif
                @if ($etat === 'arret')
                    <div class="lb-alert lb-alert-danger mt-3">L'envoi s'est arrêté après plusieurs erreurs à la suite : lis la raison ci-dessous, corrige, puis « Réessayer les erreurs ».</div>
                @endif
            @endif
        </div>

        @if ($erreurs->isNotEmpty())
            <div class="lb-card mt-4" style="padding:16px 18px;max-width:760px">
                <div class="lb-label">En erreur</div>
                @foreach ($erreurs as $e)
                    <div style="font-size:12.5px;margin-top:6px">
                        <b>{{ $e->contact?->nomComplet() }}</b> · {{ $e->email }}<br>
                        <span style="color:var(--terra)">{{ $e->erreur }}</span>
                    </div>
                @endforeach
            </div>
        @endif
    @endif
</div>
