<div>
    <a href="{{ route('prospection.index') }}" class="lb-muted" style="font-size:13px;text-decoration:none" wire:navigate>← Retour à la prospection</a>

    <div class="mt-4 flex flex-wrap items-end justify-between gap-3">
        <div>
            <div class="lb-eyebrow">WhatsApp &amp; Telegram</div>
            <h1 class="lb-h1">Encarts &amp; liens d'entrée</h1>
            <p class="lb-muted" style="font-size:13px;margin-top:4px;max-width:54rem">
                Un encart, c'est un message prêt : un texte, une image et un lien. Tu l'envoies toi-même sur WhatsApp depuis une fiche ou « À relancer ».
                Ses <b>liens d'entrée</b> (à mettre dans une pub, ta bio ou un flyer) font écrire la personne en premier : sur WhatsApp, avec un message déjà écrit ;
                sur Telegram, ton robot lui envoie l'encart tout seul et crée sa fiche.
            </p>
        </div>
        @if ($editionId === null)
            <button type="button" wire:click="nouveau" class="lb-btn lb-btn-primary">+ Nouvel encart</button>
        @endif
    </div>

    @if (session('message'))
        <div class="lb-alert lb-alert-success mt-4">{{ session('message') }}</div>
    @endif

    {{-- Numéro WhatsApp Business (liens d'entrée) --}}
    <div class="lb-card mt-4 flex flex-wrap items-end gap-3" style="padding:16px">
        <div style="flex:1;min-width:16rem">
            <label for="whatsappNumero" class="lb-label">Ton numéro WhatsApp Business</label>
            <input id="whatsappNumero" type="text" wire:model="whatsappNumero" class="lb-field" style="margin-top:4px" placeholder="+32 470 12 34 56">
            @error('whatsappNumero') <div class="lb-error">{{ $message }}</div> @enderror
        </div>
        <button type="button" wire:click="enregistrerNumero" class="lb-btn lb-btn-ghost">Enregistrer</button>
        <p class="lb-muted" style="font-size:12px;width:100%;margin:0">
            Sert aux liens d'entrée WhatsApp.
            @if (blank($robot)) Les liens Telegram apparaîtront quand ton robot sera connecté (Réglages → Telegram). @endif
        </p>
    </div>

    {{-- Formulaire --}}
    @if ($editionId !== null)
        <div class="lb-card mt-4" style="padding:20px">
            <h3 class="lb-h3" style="font-size:19px">{{ $editionId ? 'Modifier l’encart' : 'Nouvel encart' }}</h3>

            <div class="grid gap-4 mt-3" style="grid-template-columns:repeat(auto-fit,minmax(18rem,1fr))">
                <div>
                    <label for="nom" class="lb-label">Nom</label>
                    <input id="nom" type="text" wire:model="nom" class="lb-field" style="margin-top:4px" placeholder="Aura & Chakras — janvier">
                    @error('nom') <div class="lb-error">{{ $message }}</div> @enderror

                    <label for="texte" class="lb-label" style="margin-top:12px">Texte</label>
                    <textarea id="texte" wire:model="texte" rows="9" class="lb-field" style="margin-top:4px"></textarea>
                    <p class="lb-muted" style="font-size:11.5px;margin-top:4px">
                        <code>{prenom}</code> est remplacé par le prénom du contact. Sur WhatsApp, <code>*gras*</code> et <code>_italique_</code> fonctionnent.
                    </p>
                    @error('texte') <div class="lb-error">{{ $message }}</div> @enderror
                </div>

                <div>
                    <label for="lienLibelle" class="lb-label">Bouton du lien</label>
                    <input id="lienLibelle" type="text" wire:model="lienLibelle" class="lb-field" style="margin-top:4px" placeholder="Voir le programme">
                    @error('lienLibelle') <div class="lb-error">{{ $message }}</div> @enderror

                    <label for="lienUrl" class="lb-label" style="margin-top:12px">Lien</label>
                    <input id="lienUrl" type="url" wire:model="lienUrl" class="lb-field" style="margin-top:4px" placeholder="https://…">
                    @error('lienUrl') <div class="lb-error">{{ $message }}</div> @enderror
                    <p class="lb-muted" style="font-size:11.5px;margin-top:4px">Sur Telegram, il devient un bouton sous l'encart ; sur WhatsApp, il est ajouté à la fin du texte.</p>

                    <label for="messageEntree" class="lb-label" style="margin-top:12px">Message déjà écrit (lien d'entrée WhatsApp)</label>
                    <input id="messageEntree" type="text" wire:model="messageEntree" class="lb-field" style="margin-top:4px" placeholder="Bonjour, je voudrais le programme de la journée Aura & Chakras">
                    @error('messageEntree') <div class="lb-error">{{ $message }}</div> @enderror

                    <label for="image" class="lb-label" style="margin-top:12px">Image (JPG ou PNG, 5 Mo max)</label>
                    @if ($image)
                        <img src="{{ $image->temporaryUrl() }}" alt="Aperçu de l'image" style="max-width:220px;border-radius:10px;margin-top:6px;display:block">
                    @elseif ($encartEdite?->image && ! $retirerImage)
                        <img src="{{ $encartEdite->urlImage() }}" alt="Image actuelle" style="max-width:220px;border-radius:10px;margin-top:6px;display:block">
                        <button type="button" wire:click="$set('retirerImage', true)" class="lb-accent" style="font-size:12px;background:none;border:0;cursor:pointer;padding:0;margin-top:4px">Retirer l'image</button>
                    @endif
                    <input id="image" type="file" wire:model="image" accept="image/jpeg,image/png" class="lb-field" style="margin-top:6px">
                    <div wire:loading wire:target="image" class="lb-muted" style="font-size:12px">Chargement de l'image…</div>
                    @error('image') <div class="lb-error">{{ $message }}</div> @enderror
                </div>
            </div>

            <div class="flex flex-wrap gap-2 mt-4">
                <button type="button" wire:click="enregistrer" class="lb-btn lb-btn-primary" wire:loading.attr="disabled" wire:target="enregistrer,image">Enregistrer</button>
                <button type="button" wire:click="annuler" class="lb-btn lb-btn-ghost">Annuler</button>
            </div>
        </div>
    @endif

    {{-- Bibliothèque --}}
    <div class="grid gap-4 mt-5" style="grid-template-columns:repeat(auto-fill,minmax(21rem,1fr))">
        @forelse ($encarts as $encart)
            @php
                $lienWa = $encart->lienEntreeWhatsapp();
                $lienTg = $encart->lienEntreeTelegram();
            @endphp
            <div class="lb-card" wire:key="encart-{{ $encart->id }}" style="padding:16px;{{ $encart->archive_le ? 'opacity:.6' : '' }}"
                 x-data="{ copie: null, qr: null }">
                <div class="flex items-start gap-3">
                    @if ($encart->image)
                        <img src="{{ $encart->urlImage() }}" alt="" style="width:72px;height:72px;object-fit:cover;border-radius:10px;flex:none">
                    @endif
                    <div style="min-width:0;flex:1">
                        <div class="lb-h3" style="font-size:17px">{{ $encart->nom }}</div>
                        <div class="lb-muted" style="font-size:12px;margin-top:2px">
                            {{ $encart->envois_count }} envoi(s) noté(s) · {{ $encart->contacts_arrives_count }} contact(s) arrivé(s) par ses liens
                            @if ($encart->archive_le) · archivé @endif
                        </div>
                    </div>
                </div>

                <div style="white-space:pre-line;font-size:13px;margin-top:10px;max-height:9.5em;overflow:auto;background:var(--surface-2, transparent);border-radius:8px">{{ $encart->texteWhatsapp('Marie') }}</div>

                {{-- Liens d'entrée --}}
                <div style="margin-top:12px;border-top:1px solid var(--border);padding-top:10px">
                    <div class="lb-label" style="font-size:12.5px">Liens d'entrée</div>
                    @foreach (['WhatsApp' => $lienWa, 'Telegram' => $lienTg] as $canal => $lien)
                        <div class="flex flex-wrap items-center gap-2" style="margin-top:6px;font-size:12.5px">
                            <span style="width:5.5rem">{{ $canal }}</span>
                            @if ($lien)
                                <button type="button" class="lb-accent" style="font-size:12px;font-weight:600;background:none;border:0;cursor:pointer;padding:0"
                                        x-on:click="navigator.clipboard.writeText(@js($lien)); copie = @js($canal); setTimeout(() => copie = null, 2000)">
                                    <span x-show="copie !== @js($canal)">Copier le lien</span>
                                    <span x-show="copie === @js($canal)" x-cloak>Copié ✓</span>
                                </button>
                                <button type="button" class="lb-accent" style="font-size:12px;font-weight:600;background:none;border:0;cursor:pointer;padding:0"
                                        x-on:click="qr = qr === @js($canal) ? null : @js($canal); $nextTick(() => qr && window.dessinerQr($refs['qr' + @js($canal)], @js($lien)))">
                                    QR code
                                </button>
                            @else
                                <span class="lb-muted" style="font-size:12px">{{ $canal === 'WhatsApp' ? 'Enregistre ton numéro ci-dessus' : 'Connecte ton robot (Réglages → Telegram)' }}</span>
                            @endif
                        </div>
                        @if ($lien)
                            <div x-show="qr === @js($canal)" x-cloak style="margin-top:8px">
                                <canvas x-ref="qr{{ $canal }}" style="border-radius:8px;background:#fff"></canvas>
                                <div>
                                    <a href="#" class="lb-accent" style="font-size:12px;font-weight:600"
                                       x-on:click.prevent="const a = document.createElement('a'); a.href = $refs['qr' + @js($canal)].toDataURL('image/png'); a.download = @js('qr-'.$encart->code.'-'.strtolower($canal).'.png'); a.click()">
                                        Télécharger le QR code
                                    </a>
                                </div>
                            </div>
                        @endif
                    @endforeach
                </div>

                @php $arrives = $encart->contactsArrives()->latest('id')->limit(5)->get(); @endphp
                @if ($arrives->isNotEmpty())
                    <div class="lb-muted" style="font-size:12px;margin-top:10px">
                        Derniers arrivés :
                        @foreach ($arrives as $c)
                            <a href="{{ route('contacts.fiche', $c) }}" wire:navigate style="color:var(--accent)">{{ $c->nomComplet() }}</a>@if (! $loop->last), @endif
                        @endforeach
                    </div>
                @endif

                <div class="flex flex-wrap gap-2" style="margin-top:12px">
                    <button type="button" wire:click="modifier({{ $encart->id }})" class="lb-btn lb-btn-ghost" style="padding:6px 11px;font-size:12px">Modifier</button>
                    <button type="button" wire:click="dupliquer({{ $encart->id }})" class="lb-btn lb-btn-ghost" style="padding:6px 11px;font-size:12px">Dupliquer</button>
                    @if ($encart->archive_le)
                        <button type="button" wire:click="restaurer({{ $encart->id }})" class="lb-btn lb-btn-ghost" style="padding:6px 11px;font-size:12px">Restaurer</button>
                    @else
                        <button type="button" wire:click="archiver({{ $encart->id }})" wire:confirm="Archiver cet encart ? Ses liens d'entrée Telegram ne répondront plus."
                                class="lb-btn lb-btn-ghost" style="padding:6px 11px;font-size:12px">Archiver</button>
                    @endif
                </div>
            </div>
        @empty
            <div class="lb-placeholder" style="grid-column:1/-1">
                Aucun encart pour l'instant. Commence par « + Nouvel encart » : par exemple la journée Aura &amp; Chakras, avec son image et le lien du programme.
            </div>
        @endforelse
    </div>

    @if ($archives > 0)
        <label class="lb-muted flex items-center gap-2 mt-4" style="font-size:12.5px">
            <input type="checkbox" wire:model.live="voirArchives"> Voir les encarts archivés ({{ $archives }})
        </label>
    @endif

    <div class="lb-card mt-6" style="padding:16px 18px">
        <h3 class="lb-h3" style="font-size:16px">Côté WhatsApp Business, une fois pour toutes</h3>
        <ul class="lb-muted" style="font-size:12.5px;margin:6px 0 0 18px;list-style:disc">
            <li><b>Message d'accueil</b> (Outils professionnels → Message d'accueil) : il part tout seul au premier message de quelqu'un.</li>
            <li><b>Réponses rapides</b> (Outils professionnels → Réponses rapides) : enregistre chaque encart avec son image sous un raccourci, par ex. <code>/aura</code>.</li>
            <li>Dans une <b>pub « clic vers WhatsApp »</b> (Meta), colle le « message déjà écrit » de l'encart comme message prérempli.</li>
        </ul>
    </div>
</div>
