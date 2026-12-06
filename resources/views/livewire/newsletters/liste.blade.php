<div>
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <div class="lb-eyebrow">{{ $abonnes }} abonné(s)</div>
            <h1 class="lb-h1">Newsletter</h1>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('reglages.newsletter') }}" class="lb-btn lb-btn-ghost" wire:navigate>Réglages de la newsletter</a>
            <button type="button" wire:click="nouvelle" class="lb-btn lb-btn-primary">+ Nouvelle newsletter</button>
        </div>
    </div>

    <div class="lb-people mt-5">
        @forelse ($newsletters as $n)
            <div class="lb-prow" wire:key="nl-{{ $n->id }}">
                <span class="lb-tag" style="{{ $n->statut === 'envoyee' ? 'background:var(--mint-tint);color:var(--mint-deep)' : 'background:var(--gold-tint);color:var(--accent)' }}">{{ $n->libelleStatut() }}</span>
                <a href="{{ route('newsletters.editer', $n) }}" wire:navigate style="min-width:0;flex:1;text-decoration:none;color:inherit">
                    <div class="nm lb-truncate">{{ $n->objet }}</div>
                    <div class="mt lb-truncate">Modifiée le {{ $n->updated_at->format('d/m/Y') }}@if ($n->test_envoye_le) · test envoyé le {{ $n->test_envoye_le->format('d/m/Y') }}@endif @if (! $n->estBrouillon()) · {{ $n->envois()->where('statut', 'envoye')->count() }}/{{ $n->envois()->count() }} envoyée(s)@endif</div>
                </a>
                <div style="margin-left:auto;display:flex;gap:8px;flex:none">
                    <button type="button" wire:click="dupliquer({{ $n->id }})" class="lb-btn lb-btn-ghost" style="padding:6px 11px;font-size:12px">Dupliquer</button>
                    @if ($n->statut === 'brouillon')
                        <button type="button" wire:click="supprimer({{ $n->id }})" wire:confirm="Supprimer ce brouillon de newsletter ?" class="lb-btn lb-btn-ghost" style="padding:6px 11px;font-size:12px">Supprimer</button>
                    @endif
                </div>
            </div>
        @empty
            <div class="lb-placeholder">Aucune newsletter pour l'instant. « + Nouvelle newsletter » pour commencer.</div>
        @endforelse
    </div>
</div>
