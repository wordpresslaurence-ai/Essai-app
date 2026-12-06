<div>
    <a href="{{ route('newsletters.index') }}" class="lb-muted" style="font-size:13px;text-decoration:none" wire:navigate>← Toutes les newsletters</a>

    <div class="mt-3 flex flex-wrap items-end justify-between gap-3">
        <div>
            <div class="lb-eyebrow">Newsletter · {{ $newsletter->statut === 'brouillon' ? 'brouillon' : $newsletter->statut }}</div>
            <h1 class="lb-h1">{{ $objet ?: 'Sans objet' }}</h1>
        </div>
        <div class="flex flex-wrap gap-2">
            @if ($newsletter->estBrouillon())
                <button type="button" wire:click="enregistrer" class="lb-btn lb-btn-ghost">
                    <span wire:loading.remove wire:target="enregistrer">Enregistrer</span><span wire:loading wire:target="enregistrer">Enregistrement…</span>
                </button>
            @endif
            <button type="button" wire:click="allerEnvoi" class="lb-btn lb-btn-primary">
                {{ $newsletter->estBrouillon() ? 'Passer à l’envoi →' : 'Suivre l’envoi →' }}
            </button>
        </div>
    </div>

    @unless ($newsletter->estBrouillon())
        <div class="lb-alert mt-4" style="background:var(--gold-tint);color:var(--ink)">
            Cette newsletter est {{ mb_strtolower($newsletter->libelleStatut()) }} : elle ne peut plus être modifiée. Pour en faire une nouvelle à partir d'elle, utilise « Dupliquer » dans la liste des newsletters.
        </div>
    @endunless

    @if ($identiteManquante)
        <div class="lb-alert mt-4" style="background:var(--gold-tint);color:var(--ink)">
            Avant d'envoyer, règle la boîte d'envoi, ton logo et ta photo dans
            <a href="{{ route('reglages.newsletter') }}" wire:navigate style="color:var(--accent);font-weight:600">les réglages de la newsletter</a>.
        </div>
    @endif

    <div class="grid gap-5 mt-4" style="grid-template-columns:repeat(auto-fit,minmax(min(100%,26rem),1fr));align-items:start">
        {{-- Rédaction --}}
        <div style="display:flex;flex-direction:column;gap:12px">
            <div class="lb-card" style="padding:16px">
                <label for="objet" class="lb-label">Objet</label>
                <input id="objet" type="text" wire:model.live.debounce.600ms="objet" class="lb-field" style="margin-top:4px" maxlength="200">
                @error('objet') <div class="lb-error">{{ $message }}</div> @enderror
                <label for="apercu" class="lb-label" style="margin-top:10px">Phrase d'aperçu <span class="lb-muted" style="font-weight:400">(affichée après l'objet dans la boîte de réception)</span></label>
                <input id="apercu" type="text" wire:model.live.debounce.600ms="apercu" class="lb-field" style="margin-top:4px" maxlength="250" placeholder="Ce mois-ci : une respiration pour l'hiver, et la journée du 10 janvier">
                @error('apercu') <div class="lb-error">{{ $message }}</div> @enderror
            </div>

            @foreach ($blocs as $i => $bloc)
                <div class="lb-card" style="padding:14px 16px" wire:key="bloc-{{ $i }}-{{ $bloc['type'] }}">
                    <div class="flex items-center justify-between gap-2">
                        <span class="lb-tag" style="background:var(--lav-tint,#efeafe);color:var(--lav)">{{ $types[$bloc['type']] ?? $bloc['type'] }}</span>
                        <div class="flex items-center gap-1">
                            <button type="button" wire:click="deplacer({{ $i }}, -1)" class="lb-iconbtn" style="width:30px;height:30px" title="Monter" aria-label="Monter" @disabled($i === 0)>↑</button>
                            <button type="button" wire:click="deplacer({{ $i }}, 1)" class="lb-iconbtn" style="width:30px;height:30px" title="Descendre" aria-label="Descendre" @disabled($i === count($blocs) - 1)>↓</button>
                            <button type="button" wire:click="supprimerBloc({{ $i }})" wire:confirm="Supprimer ce bloc ?" class="lb-iconbtn" style="width:30px;height:30px;color:var(--terra)" title="Supprimer" aria-label="Supprimer">×</button>
                        </div>
                    </div>

                    @switch($bloc['type'])
                        @case('titre')
                            <input type="text" wire:model.live.debounce.600ms="blocs.{{ $i }}.texte" class="lb-field" style="margin-top:8px" placeholder="Bonjour {prenom},">
                            @break
                        @case('texte')
                            <textarea wire:model.live.debounce.800ms="blocs.{{ $i }}.texte" rows="7" class="lb-field" style="margin-top:8px"
                                      placeholder="Une ligne vide sépare les paragraphes. **gras**, et les liens : [texte cliquable](https://…)"></textarea>
                            @break
                        @case('image')
                            @if (! empty($bloc['image']))
                                <img src="{{ route('newsletter.image', basename($bloc['image'])) }}" alt="" style="max-width:220px;border-radius:10px;margin-top:8px;display:block">
                            @endif
                            <input type="file" wire:model="televersements.{{ $i }}" accept="image/png,image/jpeg,image/gif" class="lb-field" style="margin-top:8px">
                            <div wire:loading wire:target="televersements.{{ $i }}" class="lb-muted" style="font-size:12px">Envoi de l'image…</div>
                            @error('televersements.'.$i) <div class="lb-error">{{ $message }}</div> @enderror
                            <div class="flex flex-wrap items-center gap-2" style="margin-top:8px">
                                <span class="lb-muted" style="font-size:12.5px">Largeur :</span>
                                @foreach (\App\Services\Newsletter\RenduNewsletter::TAILLES_IMAGE as $cleTaille => $taille)
                                    <button type="button" wire:click="$set('blocs.{{ $i }}.taille', '{{ $cleTaille }}')"
                                            class="lb-btn {{ ($bloc['taille'] ?? 'pleine') === $cleTaille ? 'lb-btn-primary' : 'lb-btn-ghost' }}" style="padding:5px 11px;font-size:12px">{{ $taille['libelle'] }}</button>
                                @endforeach
                            </div>
                            <input type="text" wire:model.live.debounce.600ms="blocs.{{ $i }}.alt" class="lb-field" style="margin-top:6px" placeholder="Description de l'image (lue si l'image ne s'affiche pas)">
                            <input type="text" wire:model.live.debounce.600ms="blocs.{{ $i }}.url" class="lb-field" style="margin-top:6px" placeholder="Lien au clic sur l'image (facultatif)">
                            @error('blocs.'.$i.'.url') <div class="lb-error">{{ $message }}</div> @enderror
                            @break
                        @case('bouton')
                            <input type="text" wire:model.live.debounce.600ms="blocs.{{ $i }}.texte" class="lb-field" style="margin-top:8px" placeholder="Texte du bouton (ex. Découvrir la journée)">
                            <input type="text" wire:model.live.debounce.600ms="blocs.{{ $i }}.url" class="lb-field" style="margin-top:6px" placeholder="https://www.homeharmony.be/…">
                            @error('blocs.'.$i.'.url') <div class="lb-error">{{ $message }}</div> @enderror
                            @break
                        @default
                            <p class="lb-muted" style="font-size:12.5px;margin-top:6px">Trois petits points aux couleurs du logo, pour séparer deux parties.</p>
                    @endswitch
                </div>
            @endforeach

            <div class="lb-card" style="padding:12px 16px">
                <span class="lb-muted" style="font-size:12.5px;margin-right:6px">Ajouter :</span>
                @foreach ($types as $cle => $libelle)
                    <button type="button" wire:click="ajouterBloc('{{ $cle }}')" class="lb-btn lb-btn-ghost" style="padding:6px 11px;font-size:12.5px">+ {{ $libelle }}</button>
                @endforeach
                <p class="lb-muted" style="font-size:11.5px;margin-top:6px"><code>{prenom}</code> est remplacé par le prénom de chaque abonné (et disparaît s'il est inconnu).</p>
            </div>

            <div class="lb-card" style="padding:14px 16px">
                <div class="lb-label">Envoi test</div>
                <div class="flex flex-wrap items-center gap-2" style="margin-top:6px">
                    <input type="email" wire:model="adresseTest" class="lb-field" style="flex:1;min-width:14rem" placeholder="ton adresse">
                    <button type="button" wire:click="envoyerTest" class="lb-btn lb-btn-ghost" wire:loading.attr="disabled" wire:target="envoyerTest">
                        <span wire:loading.remove wire:target="envoyerTest">Envoyer un test</span><span wire:loading wire:target="envoyerTest">Envoi…</span>
                    </button>
                </div>
                @error('adresseTest') <div class="lb-error">{{ $message }}</div> @enderror
                @if ($errors->any() && ! $errors->has('adresseTest'))
                    <div class="lb-alert lb-alert-danger" style="margin-top:8px">Le test n'est pas parti : corrige d'abord {{ $errors->count() > 1 ? 'ces points' : 'ce point' }} (en rouge dans les blocs) : {{ implode(' ', array_unique($errors->all())) }}</div>
                @endif
                @if ($messageTest) <div class="lb-alert lb-alert-success" style="margin-top:8px">{{ $messageTest }}</div> @endif
                @if ($erreurTest) <div class="lb-alert lb-alert-danger" style="margin-top:8px">{{ $erreurTest }}</div> @endif
                <p class="lb-muted" style="font-size:11.5px;margin-top:6px">Le test part de ta boîte, avec « [TEST] » devant l'objet et le prénom « Marie ». Il compte dans tes 100 envois par jour.</p>
            </div>
        </div>

        {{-- Aperçu --}}
        <div class="lb-card" style="padding:10px;position:sticky;top:12px">
            <div class="lb-label" style="padding:4px 6px 8px">Aperçu</div>
            <iframe title="Aperçu de la newsletter" srcdoc="{{ $html }}" style="width:100%;height:78vh;border:0;border-radius:10px;background:#F6F2EA"></iframe>
        </div>
    </div>
</div>
