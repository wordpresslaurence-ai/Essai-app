{{-- Préparer un message WhatsApp (brique 019). Variables : $contact, $encarts. --}}
<div x-data="{ copieTexte: false, copieImage: null }">
    @if ($contact->sansWhatsapp())
        <div class="lb-alert lb-alert-danger" style="font-size:12.5px">
            {{ $contact->ne_plus_contacter ? 'Ce contact ne souhaite plus être contacté.' : 'Ce contact ne souhaite plus de messages WhatsApp (depuis le '.$contact->whatsapp_stop_le->format('d/m/Y').').' }}
        </div>
    @elseif (! ($numero = $contact->numeroWhatsapp()))
        <p class="lb-muted" style="font-size:12.5px">Ajoute un numéro de téléphone (avec indicatif) à la fiche pour écrire sur WhatsApp.</p>
    @else
        <div class="flex flex-wrap items-end gap-2">
            <div style="flex:1;min-width:14rem">
                <label class="lb-label" style="font-weight:500;color:var(--text-muted)">Encart</label>
                <select wire:model.live="waEncartId" class="lb-field" style="margin-top:4px">
                    <option value="">— Message libre —</option>
                    @foreach ($encarts as $e)
                        <option value="{{ $e->id }}">{{ $e->nom }}</option>
                    @endforeach
                </select>
            </div>
            @if ($encarts->isEmpty())
                <a href="{{ route('prospection.encarts') }}" wire:navigate class="lb-accent" style="font-size:12px">Créer un encart</a>
            @endif
        </div>

        <textarea wire:model="waTexte" x-ref="waTexte" rows="7" class="lb-field" style="margin-top:8px" placeholder="Ton message…"></textarea>

        @php $encartChoisi = filled($waEncartId) ? $encarts->firstWhere('id', (int) $waEncartId) : null; @endphp
        <div class="flex flex-wrap items-center gap-2" style="margin-top:8px">
            <button type="button" class="lb-btn lb-btn-primary" style="padding:7px 13px;font-size:12.5px"
                    x-on:click="window.open('https://wa.me/' + @js($numero) + '?text=' + encodeURIComponent($refs.waTexte.value), '_blank')">
                💬 Ouvrir WhatsApp avec ce texte
            </button>
            <button type="button" class="lb-btn lb-btn-ghost" style="padding:7px 13px;font-size:12.5px"
                    x-on:click="navigator.clipboard.writeText($refs.waTexte.value); copieTexte = true; setTimeout(() => copieTexte = false, 2000)">
                <span x-show="!copieTexte">Copier le texte</span><span x-show="copieTexte" x-cloak>Copié ✓</span>
            </button>
            @if ($encartChoisi?->image)
                <img src="{{ $encartChoisi->urlImage() }}" alt="" style="width:34px;height:34px;object-fit:cover;border-radius:6px">
                <button type="button" class="lb-btn lb-btn-ghost" style="padding:7px 13px;font-size:12.5px"
                        x-on:click="window.copierImage(@js($encartChoisi->urlImage())).then(() => copieImage = 'ok').catch(() => copieImage = 'non'); setTimeout(() => copieImage = null, 3000)">
                    <span x-show="!copieImage">Copier l'image</span>
                    <span x-show="copieImage === 'ok'" x-cloak>Image copiée ✓ (colle-la dans WhatsApp)</span>
                    <span x-show="copieImage === 'non'" x-cloak>Copie impossible : télécharge-la</span>
                </button>
                <a href="{{ $encartChoisi->urlImage() }}" download class="lb-accent" style="font-size:12px">Télécharger l'image</a>
            @endif
        </div>

        <div class="flex flex-wrap items-center gap-2" style="margin-top:10px;padding-top:10px;border-top:1px solid var(--border)">
            <span class="lb-muted" style="font-size:12px">Une fois envoyé :</span>
            <button type="button" wire:click="noterEnvoiManuel('whatsapp')" class="lb-btn lb-btn-ghost" style="padding:6px 12px;font-size:12.5px">✓ Noter l'envoi WhatsApp</button>
        </div>
        <p class="lb-muted" style="font-size:11.5px;margin-top:6px">
            WhatsApp s'ouvre avec le texte : ajoute l'image ou ton vocal, puis envoie. Rien ne part sans toi. Noter l'envoi le garde dans l'historique et repousse la prochaine relance.
        </p>
    @endif

    @if ($waNote)
        <div class="lb-alert lb-alert-success" style="margin-top:8px;font-size:12.5px">{{ $waNote }}</div>
    @endif
</div>
