<div x-data="{
        travail: false,
        async boucle() {
            this.travail = true;
            window.onbeforeunload = () => 'La préparation des mails est en cours.';
            try { while (await $wire.suivant()) {} } finally { this.travail = false; window.onbeforeunload = null; }
        },
    }">
    <a href="{{ route('contacts.index') }}" class="lb-muted" style="font-size:13px;text-decoration:none" wire:navigate>← Retour au carnet</a>

    <div class="mt-4">
        <div class="lb-eyebrow">Prospection · lot du {{ $lot->created_at->format('d/m/Y') }}</div>
        <h1 class="lb-h1">Mails de prospection en lot</h1>
        <p class="lb-muted" style="font-size:13px;margin-top:4px;max-width:56rem">
            Chaque mail est rédigé comme sur la fiche (même assistant, même offre pour tout le lot, angle propre à chaque contact),
            avec le lien de désinscription, puis déposé dans les brouillons de la boîte choisie. Rien n'est envoyé : tu relis et tu envoies depuis le webmail.
        </p>
    </div>

    {{-- Compteurs --}}
    <div class="flex flex-wrap items-center gap-2 mt-4">
        <span class="lb-pill">{{ $compteurs['total'] }} contact(s)</span>
        <span class="lb-pill" style="color:var(--mint-deep)">✓ {{ $compteurs['faits'] }} déposé(s)</span>
        @if ($compteurs['erreurs'] > 0)
            <span class="lb-pill" style="color:var(--terra)">{{ $compteurs['erreurs'] }} en erreur</span>
        @endif
        @if ($compteurs['attente'] > 0 && $lot->statut !== \App\Models\LotProspection::PREPARATION)
            <span class="lb-pill">{{ $compteurs['attente'] }} à préparer</span>
        @endif
    </div>

    {{-- Réglages du lot --}}
    <div class="lb-card mt-4" style="padding:18px">
        <div class="grid gap-4" style="grid-template-columns:repeat(auto-fit,minmax(16rem,1fr))">
            <div>
                <label for="categorieId" class="lb-label">Offre à présenter (tout le lot)</label>
                <select id="categorieId" wire:model="categorieId" class="lb-field" style="margin-top:4px" @disabled($lot->statut === \App\Models\LotProspection::EN_COURS)>
                    <option value="">— Choisir —</option>
                    @foreach ($offres as $offre)
                        <option value="{{ $offre->id }}">{{ $offre->libelleComplet() }}</option>
                    @endforeach
                </select>
                @error('categorieId') <div class="lb-error">{{ $message }}</div> @enderror
            </div>
            <div>
                <label for="boiteId" class="lb-label">Boîte où déposer les brouillons</label>
                <select id="boiteId" wire:model="boiteId" class="lb-field" style="margin-top:4px" @disabled($lot->statut === \App\Models\LotProspection::EN_COURS)>
                    <option value="">— Choisir —</option>
                    @foreach ($boites as $b)
                        <option value="{{ $b->id }}">{{ $b->email }}</option>
                    @endforeach
                </select>
                @error('boiteId') <div class="lb-error">{{ $message }}</div> @enderror
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-3 mt-4">
            @if ($compteurs['attente'] > 0 || $compteurs['erreurs'] > 0)
                <button type="button" class="lb-btn lb-btn-primary" x-show="!travail" x-cloak
                        x-on:click="@if ($lot->statut === \App\Models\LotProspection::EN_COURS) boucle() @else $wire.lancer().then(() => boucle()) @endif">
                    @if ($compteurs['faits'] === 0 && $compteurs['erreurs'] === 0)
                        ✍️ Préparer les {{ $compteurs['attente'] }} brouillons
                    @else
                        Reprendre
                    @endif
                </button>
            @endif
            <span x-show="travail" x-cloak class="lb-muted" style="font-size:13px">⏳ Rédaction en cours… garde cette page ouverte (15 à 30 secondes par mail).</span>
            <button type="button" x-show="travail" x-cloak wire:click="pause" class="lb-btn lb-btn-ghost">Pause</button>
            @if ($compteurs['erreurs'] > 0)
                <button type="button" x-show="!travail" wire:click="reessayer" class="lb-btn lb-btn-ghost">Réessayer les erreurs</button>
            @endif
            @if ($lot->statut === \App\Models\LotProspection::TERMINE && $compteurs['erreurs'] === 0)
                <span class="lb-alert lb-alert-success" style="margin:0;font-size:13px">✓ Lot terminé : {{ $compteurs['faits'] }} brouillon(s) dans {{ $lot->boite?->email }}. Relis-les et envoie-les depuis le webmail, idéalement 20 à 30 par jour.</span>
            @endif
        </div>
    </div>

    {{-- Contacts du lot --}}
    <div class="lb-people mt-4">
        @foreach ($lignes as $ligne)
            <div class="lb-prow" wire:key="ligne-{{ $ligne->id }}" style="flex-wrap:wrap;row-gap:8px;align-items:flex-start">
                @php
                    [$fond, $couleur, $libelle] = match ($ligne->statut) {
                        \App\Models\LotProspection::FAIT => ['var(--mint-tint)', 'var(--mint-deep)', '✓ Déposé'],
                        \App\Models\LotProspection::ERREUR => ['var(--terra-tint)', 'var(--terra)', 'Erreur'],
                        default => ['var(--gold-tint)', 'var(--accent)', 'À préparer'],
                    };
                @endphp
                <span class="lb-tag" style="background:{{ $fond }};color:{{ $couleur }}">{{ $libelle }}</span>
                <div style="min-width:12rem;flex:1">
                    <a href="{{ route('contacts.fiche', $ligne->contact) }}" wire:navigate class="nm" style="text-decoration:none;color:inherit">{{ $ligne->contact?->nomComplet() }}</a>
                    <div class="lb-muted" style="font-size:12px">{{ $ligne->contact?->email }}</div>
                    @if ($ligne->objet)
                        <div class="lb-muted" style="font-size:12px">Objet : {{ $ligne->objet }}</div>
                    @endif
                    @if ($ligne->erreur)
                        <div style="font-size:12px;color:var(--terra)">{{ $ligne->erreur }}</div>
                    @endif
                </div>
                @if ($ligne->statut !== \App\Models\LotProspection::FAIT)
                    <div style="flex:2;min-width:16rem">
                        <input type="text" wire:model="angles.{{ $ligne->id }}" class="lb-field" style="padding:7px 10px;font-size:12.5px"
                               placeholder="Angle pour ce contact (ex. salon spécialisé en balayage à Uccle)" aria-label="Angle pour {{ $ligne->contact?->nomComplet() }}"
                               @disabled($lot->statut === \App\Models\LotProspection::EN_COURS)>
                    </div>
                    @if ($lot->statut === \App\Models\LotProspection::PREPARATION)
                        <button type="button" wire:click="retirer({{ $ligne->id }})" class="lb-btn lb-btn-ghost" style="padding:6px 11px;font-size:12px" x-show="!travail">Retirer</button>
                    @endif
                @endif
            </div>
        @endforeach
    </div>
</div>
