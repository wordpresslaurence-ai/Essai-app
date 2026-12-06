<div x-data="{ confirmerSuppression: false }">
    <a href="{{ route('contacts.index') }}" class="lb-muted" style="font-size:13px;text-decoration:none" wire:navigate>← Retour au carnet</a>

    @if (session('message'))
        <div class="lb-alert lb-alert-success mt-4">{{ session('message') }}</div>
    @endif
    @if (session('debrief_ok'))
        <div class="lb-alert lb-alert-success mt-4">{{ session('debrief_ok') }}</div>
    @endif
    @if (session('erreur'))
        <div class="lb-alert lb-alert-danger mt-4">{{ session('erreur') }}</div>
    @endif
    @if ($contact->email_invalide_le)
        <div class="lb-alert lb-alert-danger mt-4">
            ✉️ Adresse e-mail invalide ({{ $contact->email }}), repérée le {{ $contact->email_invalide_le->format('d/m/Y') }} : {{ $contact->email_invalide_raison }}
            <a href="{{ route('contacts.modifier', $contact) }}" wire:navigate style="color:inherit;font-weight:600">Corriger l'adresse</a>
        </div>
    @endif
    @if ($contact->ne_plus_contacter)
        <div class="lb-alert lb-alert-danger mt-4">
            🚫 Ne plus contacter{{ $contact->desinscrit_le ? ' : désinscription confirmée par la personne le '.$contact->desinscrit_le->format('d/m/Y').' (lien du mail)' : '' }}.
        </div>
    @endif

    @php
        $oppEnCours = $contact->opportunites->whereNotIn('etape', [\App\Models\Opportunite::ETAPE_GAGNE, \App\Models\Opportunite::ETAPE_PERDU]);
        $montantEnCours = $oppEnCours->sum('montant');
        $activitesAFaire = $contact->activites->whereNull('terminee_at')->count();
    @endphp

    {{-- Titre --}}
    <div class="mt-3">
        <div class="lb-eyebrow">Fiche contact</div>
        <div class="flex items-center gap-3 flex-wrap">
            <h1 class="lb-h1" style="margin:0">{{ $contact->nomComplet() }}</h1>
            <button type="button" wire:click="basculerALaUne"
                    title="{{ $contact->a_la_une ? 'Retirer de la une' : 'Mettre à la une' }}"
                    aria-pressed="{{ $contact->a_la_une ? 'true' : 'false' }}" aria-label="Contact à la une"
                    style="background:none;border:0;cursor:pointer;font-size:26px;line-height:1;padding:0;color:{{ $contact->a_la_une ? 'var(--gold)' : 'var(--text-muted)' }}">
                {{ $contact->a_la_une ? '★' : '☆' }}
            </button>
            @if ($envoi = $contact->dernierEnvoi())
                <span class="lb-tag" style="display:inline-flex;align-items:center;gap:5px;background:var(--mint-tint);color:var(--mint-deep)" title="Mail lu dans tes envoyés, ou envoi noté dans le CRM"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="width:14px;height:14px;flex:none;color:var(--envoi)"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>Dernier mail envoyé le {{ $envoi->translatedFormat('j F Y') }}</span>
            @else
                <span class="lb-tag" style="display:inline-flex;align-items:center;gap:5px;background:var(--surface)"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="width:14px;height:14px;flex:none;color:var(--envoi)"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>Aucun mail envoyé</span>
            @endif
        </div>
        @if ($contact->suiviEnPause())
            <div class="flex items-center gap-2 flex-wrap" style="margin-top:8px">
                <span class="lb-tag" style="background:var(--gold-tint);color:var(--accent)">Conversation terminée depuis le {{ $contact->suivi_pause_le->format('d/m/Y') }}</span>
                <span class="lb-muted" style="font-size:12px">Pas de relance proposée jusqu'au prochain e-mail.</span>
                <button type="button" wire:click="basculerSuivi" class="lb-accent" style="font-size:12px;font-weight:600;background:none;border:0;cursor:pointer">Reprendre le suivi</button>
            </div>
        @endif
    </div>

    {{-- Chiffres clés --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mt-4">
        <div class="lb-card" style="padding:16px 18px">
            <div class="k" style="font-size:11px;letter-spacing:.1em;text-transform:uppercase;color:var(--text-muted);font-weight:600">Opportunités</div>
            <div class="serif" style="font-size:30px;font-weight:600;color:var(--ink);line-height:1;margin-top:6px">{{ $oppEnCours->count() }}</div>
            <div class="lb-muted" style="font-size:12px;margin-top:4px">en cours</div>
        </div>
        <div class="lb-card" style="padding:16px 18px">
            <div class="k" style="font-size:11px;letter-spacing:.1em;text-transform:uppercase;color:var(--text-muted);font-weight:600">Pipeline</div>
            <div class="serif" style="font-size:30px;font-weight:600;color:var(--accent);line-height:1;margin-top:6px;font-variant-numeric:tabular-nums">{{ number_format($montantEnCours, 0, ',', ' ') }} €</div>
            <div class="lb-muted" style="font-size:12px;margin-top:4px">en cours</div>
        </div>
        <div class="lb-card" style="padding:16px 18px">
            <div class="k" style="font-size:11px;letter-spacing:.1em;text-transform:uppercase;color:var(--text-muted);font-weight:600">Activités</div>
            <div class="serif" style="font-size:30px;font-weight:600;color:var(--ink);line-height:1;margin-top:6px">{{ $activitesAFaire }}</div>
            <div class="lb-muted" style="font-size:12px;margin-top:4px">à faire</div>
        </div>
        <div class="lb-card" style="padding:16px 18px">
            <div class="k" style="font-size:11px;letter-spacing:.1em;text-transform:uppercase;color:var(--text-muted);font-weight:600">E-mails</div>
            <div class="serif" style="font-size:30px;font-weight:600;color:var(--ink);line-height:1;margin-top:6px">{{ $contact->emails->count() }}</div>
            <div class="lb-muted" style="font-size:12px;margin-top:4px">échangé(s)</div>
        </div>
    </div>

    {{-- Corps : 2 colonnes --}}
    <div class="grid gap-5 lg:grid-cols-3 mt-5">

        {{-- ===================== Colonne principale ===================== --}}
        <div class="lg:col-span-2" style="display:flex;flex-direction:column;gap:20px">

            {{-- Activités (remontées en haut) --}}
            <div class="lb-card" style="padding:20px">
                <div class="flex items-center justify-between">
                    <h3 class="lb-h3" style="font-size:19px">Activités</h3>
                    <span style="display:inline-flex;gap:14px;align-items:center">
                        <button type="button" wire:click="$toggle('whatsappOuvert')" class="lb-accent" style="font-size:12.5px;font-weight:600;background:none;border:0;cursor:pointer">💬 Noter un échange WhatsApp</button>
                        <a href="{{ route('activites.creer', ['contact' => $contact->id]) }}" class="lb-accent" style="font-size:12.5px;font-weight:600;text-decoration:none" wire:navigate>+ Ajouter</a>
                    </span>
                </div>
                @if ($whatsappOuvert)
                    <form wire:submit="noterWhatsapp" style="margin-top:12px">
                        <label for="whatsappFichier" class="lb-label" style="font-weight:500;color:var(--text-muted)">Déposer une discussion exportée (.txt ou .zip)</label>
                        <input id="whatsappFichier" type="file" wire:model="whatsappFichier" accept=".txt,.zip" class="lb-field">
                        @error('whatsappFichier') <p class="lb-error">{{ $message }}</p> @enderror
                        <div wire:loading wire:target="whatsappFichier" class="lb-muted" style="font-size:12px;margin-top:6px">Lecture du fichier…</div>

                        <label for="whatsappTexte" class="lb-label" style="font-weight:500;color:var(--text-muted);margin-top:12px">Ou colle la conversation, ou résume-la</label>
                        <textarea id="whatsappTexte" rows="6" wire:model="whatsappTexte" class="lb-field" placeholder="Dans WhatsApp : ouvre la discussion → ⋮ → Plus → Exporter la discussion → Sans médias. Ou copie simplement les messages."></textarea>
                        @error('whatsappTexte') <p class="lb-error">{{ $message }}</p> @enderror
                        <div class="flex items-center justify-end gap-3" style="margin-top:8px">
                            <button type="button" wire:click="$set('whatsappOuvert', false)" class="lb-btn lb-btn-ghost" style="padding:7px 13px;font-size:12.5px">Annuler</button>
                            <button type="submit" class="lb-btn lb-btn-primary" style="padding:7px 13px;font-size:12.5px">Enregistrer</button>
                        </div>
                        <p class="lb-muted" style="font-size:11.5px;margin-top:6px">Le CRM ne lit pas WhatsApp : ce texte est gardé dans l'historique et l'assistant en tient compte. Une discussion exportée est reconnue : si tu la réimportes plus tard, seuls les nouveaux messages sont ajoutés.</p>
                    </form>
                @endif
                <div class="lb-people mt-3">
                    @forelse ($contact->activites as $a)
                        <a href="{{ route('activites.modifier', $a) }}" class="lb-prow" wire:navigate wire:key="ac-{{ $a->id }}" style="text-decoration:none">
                            <span class="lb-dot" style="width:10px;height:10px;background:var(--{{ \App\Models\Activite::couleurType($a->type) }})"></span>
                            <div style="min-width:0">
                                <div class="nm lb-truncate" style="{{ $a->estTerminee() ? 'text-decoration:line-through;color:var(--text-muted)' : '' }}">{{ $a->titre }}</div>
                                <div class="mt">{{ $a->libelleType() }}@if ($a->echeance) · {{ $a->echeance->translatedFormat('d/m/Y') }}@endif</div>
                            </div>
                            @if ($a->estTerminee())<span class="lb-tag lb-b-firm" style="margin-left:auto">✓</span>@elseif ($a->enRetard())<span class="lb-tag" style="margin-left:auto;background:var(--terra-tint);color:var(--terra)">En retard</span>@endif
                        </a>
                    @empty
                        <div class="lb-placeholder">Aucune activité.</div>
                    @endforelse
                </div>
            </div>

            {{-- Profil yoga & prospection --}}
            @php
                $champsProfil = [
                    'Discipline enseignée' => $contact->discipline,
                    'Précisions sur les disciplines' => $contact->discipline_precision,
                    'Expérience du yoga' => $contact->libelleExperienceYoga(),
                    'Précisions sur le public' => $contact->public_precision,
                    'Formats proposés' => $contact->formats_proposes,
                    'Langues de communication' => $contact->langues,
                    'Fait observé' => $contact->fait_observe,
                    'Angle de premier contact' => $contact->angle_contact,
                    'Rôle commercial envisagé' => $contact->role_commercial,
                    'Priorité de prospection' => $contact->libellePriorite(),
                    'Intérêt exprimé' => $contact->interet_exprime,
                    'Besoin exprimé' => $contact->besoin_exprime,
                    'URL des sources' => $contact->url_sources,
                    'Date de vérification' => $contact->date_verification?->translatedFormat('d/m/Y'),
                ];
                $champsProfil = array_filter($champsProfil, fn ($v) => filled($v));
                $aProfilYoga = $champsProfil !== [];
            @endphp
            @if ($aProfilYoga)
                <div class="lb-card" style="padding:20px" x-data="{ ouvert: false }">
                    <button type="button" x-on:click="ouvert = !ouvert"
                            style="width:100%;display:flex;align-items:center;justify-content:space-between;gap:12px;background:none;border:0;cursor:pointer;padding:0;text-align:left">
                        <h3 class="lb-h3" style="font-size:19px;margin:0">Profil yoga &amp; prospection</h3>
                        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="var(--text-muted)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                             style="flex:none;transition:transform .2s" x-bind:style="ouvert ? 'transform:rotate(180deg)' : ''">
                            <polyline points="6 9 12 15 18 9"></polyline>
                        </svg>
                    </button>
                    <div class="lb-people mt-3" x-show="ouvert" x-cloak x-transition>
                        @foreach ($champsProfil as $libelle => $valeur)
                            <div class="lb-prow" style="display:block;padding:12px 14px">
                                <div class="nm">{{ $libelle }}</div>
                                <div style="margin-top:4px;color:var(--text);font-size:14px;line-height:1.5;white-space:pre-line">{{ $valeur }}</div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            {{-- Opportunités --}}
            <div class="lb-card" style="padding:20px">
                <div class="flex items-center justify-between">
                    <h3 class="lb-h3" style="font-size:19px">Opportunités</h3>
                    <a href="{{ route('pipeline.creer', ['contact' => $contact->id]) }}" class="lb-accent" style="font-size:12.5px;font-weight:600;text-decoration:none" wire:navigate>+ Ajouter</a>
                </div>
                <div class="lb-people mt-3">
                    @forelse ($contact->opportunites as $op)
                        <a href="{{ route('pipeline.modifier', $op) }}" class="lb-prow" wire:navigate wire:key="op-{{ $op->id }}" style="text-decoration:none">
                            <span class="lb-dot" style="width:10px;height:10px;background:var(--{{ \App\Models\Opportunite::couleurEtape($op->etape) }})"></span>
                            <div style="min-width:0"><div class="nm lb-truncate">{{ $op->titre }}</div><div class="mt">{{ $op->libelleEtape() }}@if ($op->libelleRole()) · {{ $op->libelleRole() }}@endif</div></div>
                            @if ($op->montant)<span class="serif" style="margin-left:auto;font-weight:600;color:var(--accent)">{{ number_format($op->montant, 0, ',', ' ') }} €</span>@endif
                        </a>
                    @empty
                        <div class="lb-placeholder">Aucune opportunité.</div>
                    @endforelse
                </div>
            </div>

            {{-- Personnes rattachées (entreprise) --}}
            @if ($contact->estEntreprise())
                <div class="lb-card" style="padding:20px">
                    <div class="flex items-center justify-between">
                        <h3 class="lb-h3" style="font-size:19px">Personnes de cette entreprise</h3>
                        <a href="{{ route('contacts.creer', ['entreprise' => $contact->id]) }}" class="lb-accent" style="font-size:12.5px;font-weight:600;text-decoration:none" wire:navigate>+ Ajouter une personne</a>
                    </div>
                    <div class="lb-people mt-3">
                        @forelse ($contact->personnes as $p)
                            <a href="{{ route('contacts.fiche', $p) }}" class="lb-prow" wire:navigate wire:key="p-{{ $p->id }}" style="text-decoration:none">
                                <span class="lb-av lb-av-44 lb-av-{{ $p->couleurAvatar() }}">{{ $p->initiales() }}</span>
                                <div style="min-width:0"><div class="nm lb-truncate">{{ $p->nomComplet() }}</div><div class="mt lb-truncate">{{ $p->fonction }}</div></div>
                            </a>
                        @empty
                            <div class="lb-placeholder">Aucune personne rattachée.</div>
                        @endforelse
                    </div>
                </div>
            @endif

            {{-- Inscriptions aux sessions --}}
            @if ($contact->inscriptions->isNotEmpty())
                <div class="lb-card" style="padding:20px">
                    <h3 class="lb-h3" style="font-size:19px">Inscriptions</h3>
                    <div class="lb-people mt-3">
                        @foreach ($contact->inscriptions as $ins)
                            @if ($ins->seance)
                                <a href="{{ route('sessions.fiche', $ins->seance) }}" class="lb-prow" wire:navigate wire:key="ins-{{ $ins->id }}" style="text-decoration:none">
                                    <span class="lb-tag" style="{{ $ins->estEnAttente() ? 'background:var(--gold-tint);color:var(--accent)' : 'background:var(--mint-tint);color:var(--mint-deep)' }}">{{ $ins->estEnAttente() ? 'En attente' : 'Confirmé' }}</span>
                                    <div style="min-width:0">
                                        <div class="nm lb-truncate">{{ $ins->seance->titre }}</div>
                                        @if ($ins->seance->date_debut)<div class="mt">{{ $ins->seance->date_debut->translatedFormat('d/m/Y') }}</div>@endif
                                    </div>
                                </a>
                            @endif
                        @endforeach
                    </div>
                </div>
            @endif

            {{-- Emails --}}
            <div class="lb-card" style="padding:20px">
                <div class="flex items-center justify-between">
                    <h3 class="lb-h3" style="font-size:19px">E-mails</h3>
                    @if ($contact->emails->isNotEmpty())
                        <div class="flex items-center gap-3 flex-wrap">
                            <span class="lb-muted" style="font-size:12px">{{ $contact->emails->count() }} message(s)</span>
                            <button type="button" wire:click="redigerReponse" class="lb-btn lb-btn-primary"
                                    style="padding:6px 12px;font-size:12.5px;white-space:nowrap"
                                    wire:loading.attr="disabled" wire:target="redigerReponse">
                                <span wire:loading.remove wire:target="redigerReponse">✉️ Proposer une réponse</span>
                                <span wire:loading wire:target="redigerReponse">Rédaction…</span>
                            </button>
                            <button type="button" wire:click="viderEmails"
                                    wire:confirm="Vider tout l'historique e-mails de ce contact ? (Un e-mail encore présent dans ta boîte pourra revenir à la prochaine synchro.)"
                                    class="lb-btn lb-btn-ghost" style="padding:5px 11px;font-size:12px">Vider l'historique</button>
                        </div>
                    @endif
                </div>
                <div class="lb-people mt-3">
                    @forelse (($tousMails ? $contact->emails : $contact->emails->take(6)) as $mail)
                        <div class="lb-prow" wire:key="mail-{{ $mail->id }}">
                            @if ($mail->estEntrant())
                                <span class="lb-tag" style="background:var(--lav-tint);color:var(--lav)">Reçu</span>
                            @else
                                <span class="lb-tag" style="background:var(--mint-tint);color:var(--mint-deep)">Envoyé</span>
                            @endif
                            <div style="min-width:0;flex:1;cursor:pointer" wire:click="ouvrirMail({{ $mail->id }})" title="Voir le mail complet">
                                <div class="nm lb-truncate">{{ $mail->objet ?: '(sans objet)' }}</div>
                                <div class="mt lb-truncate">{{ $mail->extrait }}</div>
                            </div>
                            <span class="lb-muted" style="font-size:12px;white-space:nowrap">{{ $mail->date_email?->translatedFormat('d/m/Y') }}</span>
                            <button type="button" wire:click="supprimerEmail({{ $mail->id }})"
                                    wire:confirm="Supprimer cet e-mail de la fiche ?"
                                    class="lb-iconbtn" style="width:30px;height:30px;color:var(--terra);flex:none;margin-left:8px" title="Supprimer" aria-label="Supprimer cet e-mail">×</button>
                        </div>
                    @empty
                        <div class="lb-placeholder">Aucun e-mail synchronisé.</div>
                    @endforelse
                </div>

                @if (! $tousMails && $contact->emails->count() > 6)
                    <button type="button" wire:click="voirTousMails" class="lb-btn lb-btn-ghost" style="margin-top:10px;font-size:12.5px">
                        Voir tout ({{ $contact->emails->count() }})
                    </button>
                @endif

                {{-- Modale : mail complet --}}
                @php $mailOuvert = $mailOuvertId ? $contact->emails->firstWhere('id', $mailOuvertId) : null; @endphp
                @if ($mailOuvert)
                    <div class="lb-modal-backdrop" x-on:click.self="$wire.fermerMail()" x-on:keydown.escape.window="$wire.fermerMail()">
                        <div class="lb-modal" style="max-width:640px;max-height:82vh;overflow:auto" x-data="{ copie: false }">
                            <div class="flex items-start justify-between gap-3">
                                <div style="min-width:0">
                                    @if ($mailOuvert->estEntrant())
                                        <span class="lb-tag" style="background:var(--lav-tint);color:var(--lav)">↘ Reçu</span>
                                    @else
                                        <span class="lb-tag" style="background:var(--mint-tint);color:var(--mint-deep)">↗ Envoyé</span>
                                    @endif
                                    <h3 class="lb-h3" style="font-size:19px;margin-top:8px">{{ $mailOuvert->objet ?: '(sans objet)' }}</h3>
                                    <p class="lb-muted" style="font-size:12.5px;margin-top:2px">
                                        {{ $mailOuvert->date_email?->translatedFormat('d/m/Y à H:i') }} · {{ $mailOuvert->estEntrant() ? 'de' : 'à' }} {{ $mailOuvert->estEntrant() ? $mailOuvert->de : $mailOuvert->a }}
                                    </p>
                                </div>
                                <button type="button" wire:click="fermerMail" class="lb-iconbtn" style="flex:none" aria-label="Fermer">×</button>
                            </div>
                            <div style="white-space:pre-wrap;word-break:break-word;margin-top:14px;font-size:13.5px;line-height:1.6;color:var(--text)">{{ $mailOuvert->corps ?: $mailOuvert->extrait ?: '(corps non enregistré)' }}</div>
                            <div class="flex justify-end gap-2 mt-5">
                                <button type="button" class="lb-btn lb-btn-ghost"
                                        x-on:click="navigator.clipboard.writeText(@js($mailOuvert->corps ?: $mailOuvert->extrait ?: '')).then(() => { copie = true; setTimeout(() => copie = false, 2000) })">
                                    <span x-show="!copie">Copier</span><span x-show="copie" x-cloak>✓ Copié</span>
                                </button>
                                <button type="button" wire:click="fermerMail" class="lb-btn lb-btn-primary">Fermer</button>
                            </div>
                        </div>
                    </div>
                @endif

                @if ($reponseErreur)
                    <div class="lb-alert lb-alert-danger mt-3">{{ $reponseErreur }}</div>
                @endif

                @if ($reponseCorps !== null)
                    <div class="lb-inset mt-4" style="padding:16px" x-data="{ copie: false }">
                        <div class="flex items-center justify-between">
                            <span style="font-size:12px;font-weight:700;color:var(--text-muted);text-transform:uppercase;letter-spacing:.06em">Brouillon de réponse</span>
                            <button type="button" class="lb-btn lb-btn-ghost" style="padding:6px 11px;font-size:12px"
                                    x-on:click="navigator.clipboard.writeText('Objet : ' + $refs.robjet.value + '\n\n' + $refs.rcorps.value).then(() => { copie = true; setTimeout(() => copie = false, 2000) })">
                                <span x-show="!copie">Copier</span>
                                <span x-show="copie" x-cloak>✓ Copié</span>
                            </button>
                        </div>
                        <label class="lb-label" style="margin-top:8px">Objet</label>
                        <input type="text" wire:model="reponseObjet" x-ref="robjet" class="lb-field">
                        <label class="lb-label" style="margin-top:8px">Corps</label>
                        <textarea wire:model="reponseCorps" x-ref="rcorps" rows="8" class="lb-field"></textarea>
                        <p class="lb-muted" style="font-size:11.5px;margin-top:6px">Brouillon — relis, ajuste, puis copie-le dans ta messagerie. <strong>Rien n'est envoyé.</strong></p>
                    </div>
                @endif
            </div>

            {{-- Analyse & relances (assistant IA) --}}
            <div class="lb-card" style="padding:20px">
                <div class="flex items-center justify-between">
                    <h3 class="lb-h3" style="font-size:19px">Analyse &amp; relances</h3>
                    <button type="button" wire:click="analyser" class="lb-btn lb-btn-ghost"
                            style="padding:7px 13px;font-size:12.5px"
                            wire:loading.attr="disabled" wire:target="analyser">
                        <span wire:loading.remove wire:target="analyser">Analyser</span>
                        <span wire:loading wire:target="analyser">Analyse en cours…</span>
                    </button>
                </div>

                @if ($analyseErreur)
                    <div class="lb-alert lb-alert-danger mt-3">{{ $analyseErreur }}</div>
                @endif

                @if ($derniereAnalyse)
                    <div class="lb-inset mt-3" style="padding:16px" x-data="{ copie: false, copieHtml: false }">
                        <div class="lb-kv"><div class="k">Résumé</div><div class="v">{{ $derniereAnalyse->resume }}</div></div>
                        @if ($derniereAnalyse->verdict)
                            <div class="lb-kv" style="margin-top:8px"><div class="k">À relancer ?</div><div class="v">
                                {{ $derniereAnalyse->verdict }}@if ($derniereAnalyse->delai_conseille) <span class="lb-muted">· {{ $derniereAnalyse->delai_conseille }}</span>@endif
                                @php $echeanceRelance = $this->echeanceRelanceProposee(); @endphp
                                <div style="margin-top:8px">
                                    <button type="button" wire:click="creerTacheRelance" class="lb-btn lb-btn-ghost" style="padding:4px 10px;font-size:12px">
                                        + Créer la tâche de relance
                                        @if ($echeanceRelance)<span class="lb-muted">· pour le {{ $echeanceRelance->translatedFormat('d/m/Y') }}</span>@endif
                                    </button>
                                </div>
                            </div></div>
                        @endif

                        @if ($derniereAnalyse->libelleIntention())
                            <div class="lb-kv" style="margin-top:8px"><div class="k">Intention</div><div class="v"><span class="lb-tag" style="background:var(--lav-tint);color:var(--lav)">{{ $derniereAnalyse->libelleIntention() }}</span></div></div>
                        @endif

                        @php $ic = $derniereAnalyse->infos_cles ?? []; @endphp
                        @if (filled($ic['budget'] ?? null) || filled($ic['delai'] ?? null) || filled($ic['decisions'] ?? null) || ! empty($ic['dates_rdv'] ?? []))
                            <div class="lb-kv" style="margin-top:8px"><div class="k">Infos clés</div><div class="v">
                                @if (filled($ic['budget'] ?? null))<div>💰 Budget : {{ $ic['budget'] }}</div>@endif
                                @if (filled($ic['delai'] ?? null))<div>⏱️ Délai : {{ $ic['delai'] }}</div>@endif
                                @if (! empty($ic['dates_rdv'] ?? []))<div>📅 Dates : {{ is_array($ic['dates_rdv']) ? implode(', ', $ic['dates_rdv']) : $ic['dates_rdv'] }}</div>@endif
                                @if (filled($ic['decisions'] ?? null))<div>✅ Décisions : {{ $ic['decisions'] }}</div>@endif
                            </div></div>
                        @endif

                        @if ($derniereAnalyse->etape_conseillee)
                            @php $ec = $derniereAnalyse->etape_conseillee; $ecLabel = \App\Models\Opportunite::libellesEtapes()[$ec] ?? $ec; @endphp
                            <div class="lb-kv" style="margin-top:8px"><div class="k">Étape conseillée</div>
                                <div class="v" style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
                                    <span>{{ $ecLabel }}</span>
                                    @if ($oppEnCours->isNotEmpty())
                                        <button type="button" wire:click="avancerPipeline" class="lb-btn lb-btn-ghost" style="padding:4px 10px;font-size:12px">Faire avancer</button>
                                    @else
                                        <button type="button" wire:click="creerOpportunite" class="lb-btn lb-btn-ghost" style="padding:4px 10px;font-size:12px">Créer l'opportunité</button>
                                    @endif
                                </div>
                            </div>
                        @endif

                        @if ($derniereAnalyse->temperature_conseillee)
                            @php $tc = $derniereAnalyse->temperature_conseillee; $tcLabel = \App\Models\Contact::TEMPERATURES[$tc][0] ?? $tc; @endphp
                            <div class="lb-kv" style="margin-top:8px"><div class="k">Température conseillée</div>
                                <div class="v" style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
                                    <span>{{ $tcLabel }}</span>
                                    @if ($contact->temperature !== $tc)
                                        <button type="button" wire:click="appliquerTemperature" class="lb-btn lb-btn-ghost" style="padding:4px 10px;font-size:12px">Appliquer</button>
                                    @else
                                        <span class="lb-muted" style="font-size:12px">✓ déjà appliquée</span>
                                    @endif
                                </div>
                            </div>
                        @endif

                        @if (! empty($derniereAnalyse->promesses))
                            <div style="margin-top:12px">
                                <div class="lb-label">Promesses à tenir</div>
                                @foreach ($derniereAnalyse->promesses as $i => $pr)
                                    <div class="flex items-center gap-2" style="margin-top:6px;justify-content:space-between" wire:key="prom-{{ $i }}">
                                        <span style="min-width:0;flex:1">{{ $pr['texte'] ?? '' }}@if (filled($pr['echeance'] ?? null)) <span class="lb-muted" style="font-size:12px">· {{ $pr['echeance'] }}</span>@endif</span>
                                        <button type="button" wire:click="creerRappel({{ $i }})" class="lb-btn lb-btn-ghost" style="padding:4px 10px;font-size:12px;flex:none">+ Rappel</button>
                                    </div>
                                @endforeach
                            </div>
                        @endif

                        @php $rdv = $derniereAnalyse->rdv ?? []; @endphp
                        @if (filled($rdv['date'] ?? null) || ($rdv['demande'] ?? false))
                            <div class="lb-kv" style="margin-top:12px"><div class="k">Rendez-vous</div>
                                <div class="v" style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
                                    <span>@if (filled($rdv['date'] ?? null)){{ $rdv['date'] }}@else Demande de rendez-vous @endif@if (filled($rdv['details'] ?? null)) <span class="lb-muted">· {{ $rdv['details'] }}</span>@endif</span>
                                    <button type="button" wire:click="creerTacheProposerRdv" class="lb-btn lb-btn-ghost" style="padding:4px 10px;font-size:12px">Tâche : proposer un RDV</button>
                                    @if (filled($rdv['date'] ?? null))
                                        <button type="button" wire:click="creerRdv" class="lb-btn lb-btn-ghost" style="padding:4px 10px;font-size:12px">Créer le rendez-vous</button>
                                    @endif
                                </div>
                            </div>
                        @endif

                        @if ($derniereAnalyse->brouillon)
                            <div style="margin-top:12px">
                                <div class="lb-label" style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap">
                                    <span>Brouillon proposé</span>
                                    <span style="display:inline-flex;gap:14px">
                                        <button type="button" class="lb-accent" style="font-size:12px;font-weight:600;background:none;border:0;cursor:pointer"
                                                x-on:click="navigator.clipboard.writeText(window.texteBrut($refs.brouillon.value)); copie = true; setTimeout(() => copie = false, 2000)">
                                            <span x-show="!copie">Copier</span>
                                            <span x-show="copie" x-cloak>Copié ✓</span>
                                        </button>
                                        <button type="button" class="lb-accent" style="font-size:12px;font-weight:600;background:none;border:0;cursor:pointer"
                                                x-on:click="copierAvecLiens($refs.brouillon.value); copieHtml = true; setTimeout(() => copieHtml = false, 2000)">
                                            <span x-show="!copieHtml">🔗 Copier avec liens cliquables</span>
                                            <span x-show="copieHtml" x-cloak>Copié ✓</span>
                                        </button>
                                    </span>
                                </div>
                                <textarea x-ref="brouillon" readonly rows="16" class="lb-field" style="margin-top:6px;min-height:240px;max-height:60vh;overflow-y:auto;resize:vertical;line-height:1.5">{{ $derniereAnalyse->brouillon }}</textarea>
                                <p class="lb-muted" style="font-size:11.5px;margin-top:4px">« Liens cliquables » copie le mail mis en forme : colle-le dans ta boîte mail et les libellés deviennent des liens (l'adresse longue est masquée).</p>
                            </div>
                        @endif

                        <p class="lb-muted" style="font-size:11.5px;margin-top:10px">
                            Analyse du {{ $derniereAnalyse->faite_le?->translatedFormat('d/m/Y à H:i') }} · tu copies, tu envoies depuis ta boîte mail.
                        </p>
                    </div>
                @else
                    <div class="lb-placeholder mt-3">Pas encore d'analyse. Clique sur « Analyser » pour obtenir un conseil de relance et un brouillon.</div>
                @endif
            </div>

            {{-- Telegram (brique 018) --}}
            @if ($lienTelegram || $messagesTelegram->isNotEmpty())
                <div id="telegram" class="lb-card" style="padding:20px;scroll-margin-top:16px" x-data="{ copie: false }">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h3 class="lb-h3" style="font-size:19px">Telegram</h3>
                        @if ($contact->telegramRelie())
                            <span class="lb-tag" style="background:var(--mint-tint);color:var(--mint-deep)">Compte relié{{ $contact->telegram_nom ? ' · '.$contact->telegram_nom : '' }}</span>
                        @else
                            <span class="lb-tag" style="background:var(--surface)">Pas encore relié</span>
                        @endif
                    </div>

                    @if (! $contact->telegramRelie() && $lienTelegram)
                        <p class="lb-muted" style="font-size:13px;margin-top:8px">
                            Envoie ce lien personnel à {{ $contact->prenom ?: $contact->nomComplet() }}. Quand il sera ouvert, ses messages au robot arriveront ici.
                        </p>
                        <div class="flex flex-wrap items-center gap-2" style="margin-top:8px">
                            <input type="text" readonly value="{{ $lienTelegram }}" x-ref="lien" class="lb-field" style="flex:1;min-width:14rem;font-size:12.5px" aria-label="Lien Telegram personnel">
                            <button type="button" class="lb-btn lb-btn-ghost"
                                    x-on:click="navigator.clipboard.writeText($refs.lien.value).then(() => { copie = true; setTimeout(() => copie = false, 2000) })">
                                <span x-show="!copie">Copier le lien</span><span x-show="copie" x-cloak>Copié ✓</span>
                            </button>
                        </div>
                    @endif

                    @if ($messagesTelegram->isNotEmpty())
                        <div style="margin-top:12px;display:flex;flex-direction:column;gap:8px;max-height:420px;overflow-y:auto">
                            @foreach ($messagesTelegram as $m)
                                <div wire:key="tg-{{ $m->id }}" style="max-width:85%;padding:9px 12px;border-radius:12px;font-size:13.5px;white-space:pre-line;overflow-wrap:anywhere;{{ $m->estEntrant() ? 'align-self:flex-start;background:var(--surface);color:var(--ink)' : 'align-self:flex-end;background:var(--mint-tint);color:var(--ink)' }}">{{ $m->apercu() }}
                                    <div class="lb-muted" style="font-size:11px;margin-top:3px">{{ $m->estEntrant() ? '' : 'Toi · ' }}{{ $m->created_at->translatedFormat('d/m à H:i') }}</div>
                                </div>
                            @endforeach
                        </div>
                    @endif

                    @if ($contact->telegramRelie())
                        @if ($telegramErreur)
                            <div class="lb-alert lb-alert-danger mt-3">{{ $telegramErreur }}</div>
                        @endif
                        <form wire:submit="envoyerTelegram" style="margin-top:12px">
                            <label for="telegramReponse" class="lb-label" style="font-weight:500;color:var(--text-muted)">Ta réponse</label>
                            <textarea id="telegramReponse" rows="3" wire:model="telegramReponse" class="lb-field" placeholder="Écris ta réponse, ou demande une proposition à l'assistant."></textarea>
                            @error('telegramReponse') <p class="lb-error">{{ $message }}</p> @enderror
                            <div class="flex flex-wrap items-center justify-end gap-2" style="margin-top:8px">
                                @if ($telegramEnAttente > 0)
                                    <button type="button" wire:click="marquerTelegramTraite" class="lb-btn lb-btn-ghost" style="padding:7px 13px;font-size:12.5px">Pas besoin de répondre</button>
                                @endif
                                @if ($messagesTelegram->isNotEmpty())
                                    <button type="button" wire:click="proposerReponseTelegram" class="lb-btn lb-btn-ghost" style="padding:7px 13px;font-size:12.5px"
                                            wire:loading.attr="disabled" wire:target="proposerReponseTelegram">
                                        <span wire:loading.remove wire:target="proposerReponseTelegram">✍️ Proposer une réponse</span>
                                        <span wire:loading wire:target="proposerReponseTelegram">Rédaction…</span>
                                    </button>
                                @endif
                                <button type="submit" class="lb-btn lb-btn-primary" style="padding:7px 13px;font-size:12.5px"
                                        wire:loading.attr="disabled" wire:target="envoyerTelegram">Envoyer sur Telegram</button>
                            </div>
                            <p class="lb-muted" style="font-size:11.5px;margin-top:6px">
                                Ici, « Envoyer » fait vraiment partir le message, par ton robot. Les vocaux et les photos reçus s'écoutent et se voient dans Telegram.
                                <button type="button" wire:click="delierTelegram" wire:confirm="Détacher ce compte Telegram de la fiche ? Les messages sont conservés."
                                        style="background:none;border:0;cursor:pointer;color:var(--text-muted);text-decoration:underline;font-size:11.5px">Détacher ce compte</button>
                            </p>
                        </form>
                    @endif
                </div>
            @endif

            {{-- Prospection (assistant IA) --}}
            <div id="prospection" class="lb-card" style="padding:20px;scroll-margin-top:16px" x-data="{ copie: false, copieHtml: false, copieVocal: false, ouvertMessagerie: false }">
                <h3 class="lb-h3" style="font-size:19px">Prospection</h3>

                @if ($offresProspection->isNotEmpty())
                    <label for="offreCategorieId" class="lb-label" style="font-weight:500;color:var(--text-muted);margin-top:10px">Offre à présenter</label>
                    <select id="offreCategorieId" wire:model="offreCategorieId" class="lb-field" style="margin-top:4px;max-width:28rem">
                        <option value="">— Selon la catégorie du contact —</option>
                        @foreach ($offresProspection as $offre)
                            <option value="{{ $offre->id }}">{{ $offre->libelleComplet() }}</option>
                        @endforeach
                    </select>
                    <p class="lb-muted" style="font-size:11.5px;margin-top:4px">Pour une salle, choisis l'offre à proposer (ex. Prana Vidya Niveau 1, ou Journée nettoyage des chakras).</p>
                @endif

                <label for="angleProspection" class="lb-label" style="font-weight:500;color:var(--text-muted);margin-top:10px">Angle (facultatif)</label>
                <div class="flex flex-wrap items-end gap-3" style="margin-top:4px">
                    <input id="angleProspection" type="text" wire:model="angleProspection" class="lb-field" style="flex:1;min-width:14rem"
                           placeholder="ex. enseigne le yin à Namur, croisée au salon…">
                    <button type="button" wire:click="redigerProspection" class="lb-btn lb-btn-primary"
                            @disabled($contact->ne_plus_contacter) title="{{ $contact->ne_plus_contacter ? 'Ce contact ne souhaite plus être contacté' : '' }}"
                            style="white-space:nowrap" wire:loading.attr="disabled" wire:target="redigerProspection">
                        <span wire:loading.remove wire:target="redigerProspection">✍️ Rédiger un mail de prospection</span>
                        <span wire:loading wire:target="redigerProspection">Rédaction…</span>
                    </button>
                </div>

                @if ($prospectionErreur)
                    <div class="lb-alert lb-alert-danger mt-3">{{ $prospectionErreur }}</div>
                @endif

                @if ($prospectionCorps !== null)
                    <div style="margin-top:14px">
                        <label class="lb-label" style="font-weight:500;color:var(--text-muted)">Objet</label>
                        <input type="text" wire:model="prospectionObjet" x-ref="objet" class="lb-field" style="margin-top:4px">

                        <div class="lb-label" style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-top:12px">
                            <span>Mail proposé</span>
                            <span style="display:inline-flex;gap:14px">
                                <button type="button" class="lb-accent" style="font-size:12px;font-weight:600;background:none;border:0;cursor:pointer"
                                        x-on:click="navigator.clipboard.writeText('Objet : ' + $refs.objet.value + '\n\n' + window.texteBrut($refs.corps.value)); copie = true; setTimeout(() => copie = false, 2000)">
                                    <span x-show="!copie">Copier</span>
                                    <span x-show="copie" x-cloak>Copié ✓</span>
                                </button>
                                <button type="button" class="lb-accent" style="font-size:12px;font-weight:600;background:none;border:0;cursor:pointer"
                                        x-on:click="copierAvecLiens('Objet : ' + $refs.objet.value + '\n\n' + $refs.corps.value); copieHtml = true; setTimeout(() => copieHtml = false, 2000)">
                                    <span x-show="!copieHtml">🔗 Copier avec liens cliquables</span>
                                    <span x-show="copieHtml" x-cloak>Copié ✓</span>
                                </button>
                                @if ($numeroWhatsapp = $contact->numeroWhatsapp())
                                    <button type="button" class="lb-accent" style="font-size:12px;font-weight:600;background:none;border:0;cursor:pointer"
                                            x-on:click="window.open('https://wa.me/' + @js($numeroWhatsapp) + '?text=' + encodeURIComponent(window.texteBrut($refs.corps.value)), '_blank')">
                                        💬 Envoyer par WhatsApp
                                    </button>
                                @endif
                            </span>
                        </div>
                        <textarea wire:model="prospectionCorps" x-ref="corps" rows="9" class="lb-field" style="margin-top:6px"></textarea>
                        <p class="lb-muted" style="font-size:11.5px;margin-top:4px">Les liens s'écrivent <code>[texte cliquable](adresse)</code> : seul le texte entre crochets sera cliquable dans le mail.</p>

                        @if (filled($contact->email))
                            <div class="flex flex-wrap items-center gap-2" style="margin-top:10px">
                                @if ($boitesBrouillon->isNotEmpty())
                                    @if ($boitesBrouillon->count() > 1)
                                        <select wire:model="boiteBrouillonId" class="lb-field" style="width:auto;padding:7px 10px;font-size:12.5px" aria-label="Boîte où déposer le brouillon">
                                            @foreach ($boitesBrouillon as $b)
                                                <option value="{{ $b->id }}">{{ $b->email }}</option>
                                            @endforeach
                                        </select>
                                    @endif
                                    <button type="button" wire:click="deposerBrouillon" class="lb-btn lb-btn-primary" style="padding:7px 13px;font-size:12.5px"
                                            wire:loading.attr="disabled" wire:target="deposerBrouillon">
                                        <span wire:loading.remove wire:target="deposerBrouillon">📥 Mettre dans mes brouillons (webmail){{ $boitesBrouillon->count() === 1 ? ' · '.$boitesBrouillon->first()->email : '' }}</span>
                                        <span wire:loading wire:target="deposerBrouillon">Dépôt…</span>
                                    </button>
                                @endif
                                <button type="button" class="lb-btn lb-btn-ghost" style="padding:7px 13px;font-size:12.5px"
                                        title="Copie le mail avec ses liens cliquables, puis ouvre ta messagerie : colle-le dans le corps du mail"
                                        x-on:click="window.copierAvecLiens($refs.corps.value).finally(() => { ouvertMessagerie = true; window.location.href = 'mailto:' + @js($contact->email) + '?subject=' + encodeURIComponent($refs.objet.value) })">
                                    ✉️ Ouvrir dans ma messagerie
                                </button>
                            </div>
                            <div x-show="ouvertMessagerie" x-cloak class="lb-alert lb-alert-success" style="margin-top:8px;font-size:12.5px">Le mail est copié avec ses liens cliquables : dans ta messagerie, clique dans le corps du mail puis colle-le (Ctrl+V, ou Cmd+V sur Mac).</div>
                            @if ($brouillonDepose)
                                <div class="lb-alert lb-alert-success" style="margin-top:8px">{{ $brouillonDepose }}</div>
                            @endif
                        @endif

                        @if ($prospectionVocal !== null)
                            <div style="margin-top:18px;padding-top:14px;border-top:1px solid var(--border)">
                                <div class="lb-label" style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap">
                                    <span>🎙️ Script du vocal (environ 30 secondes)</span>
                                    <button type="button" class="lb-accent" style="font-size:12px;font-weight:600;background:none;border:0;cursor:pointer"
                                            x-on:click="navigator.clipboard.writeText($refs.vocal.value); copieVocal = true; setTimeout(() => copieVocal = false, 2000)">
                                        <span x-show="!copieVocal">Copier</span>
                                        <span x-show="copieVocal" x-cloak>Copié ✓</span>
                                    </button>
                                </div>
                                <textarea wire:model="prospectionVocal" x-ref="vocal" rows="7" class="lb-field" style="margin-top:6px"></textarea>
                                <div class="flex flex-wrap items-center gap-2" style="margin-top:8px">
                                    <span class="lb-muted" style="font-size:12px">Ouvrir pour enregistrer :</span>
                                    @foreach ($contact->canauxVocal() as $canal => $lien)
                                        @if ($lien)
                                            <a href="{{ $lien }}" target="_blank" rel="noopener" class="lb-btn lb-btn-ghost" style="padding:6px 12px;font-size:12.5px">{{ $canal }}</a>
                                        @else
                                            <span class="lb-muted" style="font-size:12px">{{ $canal }} (lien non noté)</span>
                                        @endif
                                    @endforeach
                                </div>
                                <p class="lb-muted" style="font-size:11.5px;margin-top:6px">
                                    Lis-le une ou deux fois à voix haute, puis enregistre-le avec tes mots : un vocal un peu imparfait sonne plus vrai qu'un texte récité.
                                </p>
                            </div>
                        @endif

                        <p class="lb-muted" style="font-size:11.5px;margin-top:10px">
                            Relis, ajuste, puis dépose-le dans tes brouillons (liens cliquables, adressé au contact) ou copie-le — tu l'envoies depuis ta boîte mail{{ $contact->numeroWhatsapp() ? ', ou par WhatsApp (le texte s’ouvre dans la conversation, sans l’objet, et rien ne part sans ton accord)' : '' }}.@if (! $contact->numeroWhatsapp()) Pour l'envoi par WhatsApp, ajoute un numéro de téléphone à la fiche. @endif « Liens cliquables » colle le mail mis en forme (libellés cliquables, URL longue masquée).
                        </p>
                    </div>
                @else
                    <p class="lb-muted" style="font-size:12.5px;margin-top:10px">
                        L'assistant rédige un brouillon à partir de ton <a href="{{ route('reglages.assistant') }}" wire:navigate style="color:var(--accent)">pitch de prospection</a>. Rien n'est envoyé automatiquement.
                    </p>
                @endif
            </div>

            {{-- WhatsApp léger (brique 019) : encart, envoi à la main, historique, accord --}}
            <div id="whatsapp" class="lb-card" style="padding:20px;scroll-margin-top:16px">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h3 class="lb-h3" style="font-size:19px">WhatsApp</h3>
                    @if ($contact->whatsapp_stop_le)
                        <button type="button" wire:click="reprendreWhatsapp" class="lb-accent" style="font-size:12px;background:none;border:0;cursor:pointer">Réautoriser WhatsApp</button>
                    @elseif (! $contact->ne_plus_contacter)
                        <button type="button" wire:click="arreterWhatsapp" wire:confirm="Ce contact ne souhaite plus de messages WhatsApp ? Les boutons WhatsApp disparaîtront de sa fiche et des relances."
                                class="lb-accent" style="font-size:12px;background:none;border:0;cursor:pointer">Ne plus lui écrire sur WhatsApp</button>
                    @endif
                </div>

                <div style="margin-top:10px">
                    @include('livewire.partials.envoi-whatsapp', ['contact' => $contact, 'encarts' => $encarts])
                </div>

                @if ($envoisManuels->isNotEmpty())
                    <div style="margin-top:14px">
                        <div class="lb-label" style="font-size:12.5px">Envois notés (hors e-mail)</div>
                        @foreach ($envoisManuels as $envoi)
                            <div class="flex items-center gap-2" style="font-size:12.5px;margin-top:4px" wire:key="envoi-{{ $envoi->id }}">
                                <span class="lb-muted" style="width:6.5rem;flex:none">{{ $envoi->envoye_le->format('d/m/Y H:i') }}</span>
                                <span style="flex:1;min-width:0" class="lb-truncate" title="{{ $envoi->texte }}">{{ $envoi->resume() }}</span>
                                <button type="button" wire:click="supprimerEnvoiManuel({{ $envoi->id }})" wire:confirm="Retirer cet envoi de l'historique ?"
                                        class="lb-muted" style="font-size:12px;background:none;border:0;cursor:pointer" title="Retirer (noté par erreur)">✕</button>
                            </div>
                        @endforeach
                    </div>
                @endif

                <details style="margin-top:14px" @if ($contact->whatsapp_accord_source || $contact->encart_entree_id) open @endif>
                    <summary class="lb-label" style="font-size:12.5px;cursor:pointer">Accord et provenance</summary>
                    <div class="grid gap-3" style="grid-template-columns:repeat(auto-fit,minmax(12rem,1fr));margin-top:8px">
                        <div>
                            <label class="lb-label" style="font-weight:500;color:var(--text-muted);font-size:12px">Accord pour WhatsApp : comment ?</label>
                            <input type="text" wire:model="accordSource" class="lb-field" style="margin-top:4px" placeholder="M'a écrit après la pub, salon, formulaire…">
                        </div>
                        <div>
                            <label class="lb-label" style="font-weight:500;color:var(--text-muted);font-size:12px">Le</label>
                            <input type="date" wire:model="accordLe" class="lb-field" style="margin-top:4px">
                        </div>
                        <div>
                            <label class="lb-label" style="font-weight:500;color:var(--text-muted);font-size:12px">Arrivé par l'encart</label>
                            <select wire:model="encartEntreeId" class="lb-field" style="margin-top:4px">
                                <option value="">—</option>
                                @foreach (\App\Models\Encart::orderBy('nom')->get() as $e)
                                    <option value="{{ $e->id }}">{{ $e->nom }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <button type="button" wire:click="enregistrerSuiviWhatsapp" class="lb-btn lb-btn-ghost" style="padding:6px 12px;font-size:12.5px;margin-top:8px">Enregistrer</button>
                    <p class="lb-muted" style="font-size:11.5px;margin-top:6px">Un numéro trouvé en ligne n'est pas un accord : écris en priorité à ceux qui t'ont écrit ou donné leur numéro.</p>
                </details>
            </div>
        </div>

        {{-- ===================== Colonne latérale ===================== --}}
        <div style="display:flex;flex-direction:column;gap:16px">

            {{-- Newsletter --}}
            <div class="lb-card" style="padding:16px 18px">
                <div class="flex items-center justify-between gap-2">
                    <h3 class="lb-h3" style="font-size:16px">Newsletter</h3>
                    @if ($contact->abonneNewsletter())
                        <span class="lb-tag" style="background:var(--mint-tint);color:var(--mint-deep)">Abonné(e)</span>
                    @elseif ($contact->newsletter_desinscrit_le)
                        <span class="lb-tag" style="background:var(--terra-tint);color:var(--terra)">Désinscrit(e)</span>
                    @else
                        <span class="lb-tag" style="background:var(--surface);color:var(--text-muted)">Pas abonné(e)</span>
                    @endif
                </div>
                @php $derniereNl = \App\Models\NewsletterEnvoi::with('newsletter')->where('contact_id', $contact->id)->where('statut', 'envoye')->latest('envoye_le')->first(); @endphp
                @if ($derniereNl)
                    <p class="lb-muted" style="font-size:12.5px;margin-top:6px">Dernière reçue : « {{ \Illuminate\Support\Str::limit($derniereNl->newsletter?->objet, 50) }} », le {{ $derniereNl->envoye_le->format('d/m/Y') }}</p>
                @endif
                @if ($contact->abonneNewsletter())
                    <p class="lb-muted" style="font-size:12.5px;margin-top:6px">Depuis le {{ $contact->newsletter_inscrit_le->format('d/m/Y') }} · {{ $contact->newsletter_source }}</p>
                    <button type="button" wire:click="desinscrireNewsletter" wire:confirm="Désinscrire ce contact de la newsletter ?" class="lb-accent" style="font-size:12px;background:none;border:0;cursor:pointer;padding:0;margin-top:4px">Désinscrire de la newsletter</button>
                @else
                    @if ($contact->newsletter_desinscrit_le)
                        <p class="lb-muted" style="font-size:12.5px;margin-top:6px">Désinscrit(e) le {{ $contact->newsletter_desinscrit_le->format('d/m/Y') }} : ne la réinscris qu'à sa demande.</p>
                    @endif
                    <div class="flex flex-wrap items-center gap-2" style="margin-top:8px">
                        <input type="text" wire:model="newsletterSource" class="lb-field" style="flex:1;min-width:9rem;padding:6px 10px;font-size:12.5px" placeholder="Son accord : demandé au salon…">
                        <button type="button" wire:click="inscrireNewsletter" class="lb-btn lb-btn-ghost" style="padding:6px 11px;font-size:12px">Inscrire</button>
                    </div>
                    @error('newsletterSource') <div class="lb-error">{{ $message }}</div> @enderror
                @endif
            </div>

            {{-- Carte profil --}}
            <div class="lb-card" style="padding:22px;text-align:center">
                <span class="lb-av lb-av-{{ $contact->couleurAvatar() }} {{ $contact->estEntreprise() ? 'sq' : '' }}" style="width:76px;height:76px;font-size:26px;margin:0 auto">{{ $contact->initiales() }}</span>
                <h2 class="serif" style="font-size:24px;font-weight:600;color:var(--ink);margin-top:12px">{{ $contact->nomComplet() }}</h2>
                @if ($contact->estPersonne() && ($contact->fonction || $contact->entreprise))
                    <div class="lb-muted" style="font-size:13px;margin-top:2px">
                        {{ collect([$contact->fonction, $contact->entreprise?->nom])->filter()->join(' · ') }}
                    </div>
                @endif

                <div class="flex flex-wrap items-center justify-center gap-2 mt-3">
                    <span class="lb-badge {{ $contact->estEntreprise() ? 'lb-b-firm' : 'lb-b-person' }}">
                        <span class="lb-dot" style="background:{{ $contact->estEntreprise() ? 'var(--mint)' : 'var(--lav)' }}"></span>
                        {{ $contact->estEntreprise() ? 'Entreprise' : 'Personne' }}
                    </span>
                    @if ($contact->ne_plus_contacter)
                        <span class="lb-badge" style="background:var(--terra-tint);color:var(--terra)">🚫 Ne plus contacter</span>
                    @endif
                    @if ($contact->libellePriorite())
                        <span class="lb-badge" style="background:var(--gold-tint);color:var(--accent)">Priorité : {{ $contact->libellePriorite() }}</span>
                    @endif
                    @if ($contact->estArchive())
                        <span class="lb-tag" style="background:var(--gold-tint);color:var(--accent)">Archivé</span>
                    @endif
                    @if ($info = $contact->temperatureInfo())
                        <span class="lb-badge lb-av-{{ $info[1] === 'muted' ? 'gold' : $info[1] }}">{{ $contact->temperature === 'chaud' ? '🔥 ' : '' }}{{ $info[0] }}</span>
                    @endif
                    @foreach ($contact->etiquettes as $et)
                        <span class="lb-tag" style="background:var(--surface)"><span class="lb-dot" style="background:{{ $et->couleur ?: 'var(--gold)' }}"></span>{{ $et->nom }}</span>
                    @endforeach
                    @if ($contact->categorie)
                        <span class="lb-tag" style="background:var(--surface)"><span class="lb-dot" style="background:{{ $contact->categorie->couleur ?: 'var(--mint)' }}"></span>{{ $contact->categorie->libelleComplet() }}</span>
                    @endif
                </div>

                {{-- Actions rapides --}}
                <div class="flex flex-wrap items-center justify-center gap-2 mt-4">
                    @if ($contact->email)
                        <a href="mailto:{{ $contact->email }}" class="lb-iconbtn" title="Envoyer un e-mail" aria-label="Envoyer un e-mail">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>
                        </a>
                    @endif
                    @if ($contact->telephone)
                        <a href="tel:{{ preg_replace('/\s+/', '', $contact->telephone) }}" class="lb-iconbtn" title="Appeler" aria-label="Appeler">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L20 13l1 4v3a1 1 0 0 1-1 1A16 16 0 0 1 4 5a1 1 0 0 1 0-1z"/></svg>
                        </a>
                    @endif
                    <a href="{{ route('contacts.modifier', $contact) }}" class="lb-iconbtn" title="Modifier" aria-label="Modifier" wire:navigate>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/></svg>
                    </a>
                </div>

                <div class="flex flex-wrap items-center justify-center gap-2 mt-4">
                    <a href="{{ route('contacts.modifier', $contact) }}" class="lb-btn lb-btn-primary" style="padding:8px 15px;font-size:12.5px" wire:navigate>Modifier</a>
                    <a href="{{ route('contacts.debrief', $contact) }}" class="lb-btn lb-btn-ghost" style="padding:8px 15px;font-size:12.5px" wire:navigate>Débrief d'appel</a>
                    @if ($contact->estArchive())
                        <button type="button" wire:click="desarchiver" class="lb-btn lb-btn-ghost" style="padding:8px 15px;font-size:12.5px">Désarchiver</button>
                    @else
                        <button type="button" wire:click="archiver" class="lb-btn lb-btn-ghost" style="padding:8px 15px;font-size:12.5px">Archiver</button>
                    @endif
                    <button type="button" x-on:click="confirmerSuppression = true" class="lb-btn lb-btn-danger" style="padding:8px 15px;font-size:12.5px">Supprimer</button>
                </div>
            </div>

            {{-- Informations détaillées --}}
            <div class="lb-card" style="padding:20px">
                <h3 class="lb-h3" style="font-size:18px">Informations</h3>
                <div class="lb-kv" style="grid-template-columns:1fr;gap:14px;margin-top:12px">
                    <div>
                        <div class="k">E-mail</div>
                        <div class="val">
                            <svg viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>
                            @if ($contact->email)<a href="mailto:{{ $contact->email }}" class="lb-truncate">{{ $contact->email }}</a>@else — @endif
                        </div>
                        @if ($contact->adressesEmail->isNotEmpty())
                            <div style="margin-top:6px;display:flex;flex-direction:column;gap:3px">
                                @foreach ($contact->adressesEmail as $adr)
                                    <a href="mailto:{{ $adr->adresse }}" class="lb-truncate lb-muted" style="font-size:13px">{{ $adr->adresse }}</a>
                                @endforeach
                            </div>
                        @endif
                    </div>
                    <div>
                        <div class="k">Téléphone</div>
                        <div class="val">
                            <svg viewBox="0 0 24 24"><path d="M4 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L20 13l1 4v3a1 1 0 0 1-1 1A16 16 0 0 1 4 5a1 1 0 0 1 0-1z"/></svg>
                            @if ($contact->telephone)<a href="tel:{{ preg_replace('/\s+/', '', $contact->telephone) }}">{{ $contact->telephone }}</a>@else — @endif
                        </div>
                    </div>

                    <div>
                        <div class="k">Site web</div>
                        <div class="val">
                            @if ($contact->site_web)<a href="{{ $contact->site_web }}" target="_blank" rel="noopener" class="lb-truncate">{{ preg_replace('#^https?://#', '', $contact->site_web) }}</a>@else — @endif
                        </div>
                    </div>
                    @if ($contact->estPersonne())
                        <div><div class="k">Fonction</div><div class="val">{{ $contact->fonction ?: '—' }}</div></div>
                        <div>
                            <div class="k">Entreprise</div>
                            <div class="val">
                                @if ($contact->entreprise)<a href="{{ route('contacts.fiche', $contact->entreprise) }}" wire:navigate>{{ $contact->entreprise->nom }}</a>@else — @endif
                            </div>
                        </div>
                    @else
                        <div><div class="k">Secteur</div><div class="val">{{ $contact->secteur ?: '—' }}</div></div>
                        <div><div class="k">N° d'entreprise (BCE)</div><div class="val">{{ $contact->numero_entreprise ?: '—' }}</div></div>
                        <div><div class="k">N° de TVA</div><div class="val">{{ $contact->numero_tva ?: '—' }}</div></div>
                    @endif

                    @if (filled($contact->url_profil))
                        <div>
                            <div class="k">Compte / lien</div>
                            <div class="val">
                                @if ($href = $contact->urlProfilHref())
                                    <a href="{{ $href }}" target="_blank" rel="noopener noreferrer" class="lb-truncate">🔗 {{ $contact->url_profil }}</a>
                                @else
                                    🔗 {{ $contact->url_profil }}
                                @endif
                            </div>
                        </div>
                    @endif

                    @if ($contact->libelleOrigine())
                        <div>
                            <div class="k">Origine du contact</div>
                            <div class="val">{{ $contact->libelleOrigine() }}@if (filled($contact->origine_precision)) <span class="lb-muted">— {{ $contact->origine_precision }}</span>@endif</div>
                        </div>
                    @endif

                    <div>
                        <div class="k">Adresse</div>
                        <div class="val">
                            {{ collect([$contact->adresse_rue, trim(($contact->adresse_code_postal ?? '').' '.($contact->adresse_ville ?? '')), $contact->region, $contact->adresse_pays])->filter()->join(', ') ?: '—' }}
                        </div>
                    </div>

                    @php $reseaux = array_filter(['LinkedIn' => $contact->linkedin, 'Instagram' => $contact->instagram, 'Facebook' => $contact->facebook]); @endphp
                    @if ($reseaux !== [])
                        <div>
                            <div class="k">Réseaux sociaux</div>
                            <div class="val" style="flex-wrap:wrap;gap:6px 14px">
                                @foreach ($reseaux as $nom => $lien)
                                    <span>{{ $nom }} : <span class="lb-muted">{{ $lien }}</span></span>
                                @endforeach
                            </div>
                        </div>
                    @endif
                    @if (filled($contact->langues))
                        <div><div class="k">Langues</div><div class="val">{{ $contact->langues }}</div></div>
                    @endif
                    @if ($contact->capacite)
                        <div><div class="k">Capacité</div><div class="val">{{ $contact->capacite }} personnes</div></div>
                    @endif
                    @if (filled($contact->tarif))
                        <div><div class="k">Tarif de location</div><div class="val">{{ $contact->tarif }}</div></div>
                    @endif
                    @if (filled($contact->iban))
                        <div><div class="k">IBAN</div><div class="val" style="font-variant-numeric:tabular-nums">{{ $contact->iban }}</div></div>
                    @endif
                    @if (filled($contact->bic))
                        <div><div class="k">BIC / SWIFT</div><div class="val">{{ $contact->bic }}</div></div>
                    @endif

                    @if ($contact->notes)
                        <div>
                            <div class="k">Notes</div>
                            <div class="val" style="white-space:pre-line;display:block;margin-top:6px">{{ $contact->notes }}</div>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    {{-- Modale de suppression --}}
    <div x-cloak x-show="confirmerSuppression" x-transition class="lb-modal-backdrop"
         x-on:keydown.escape.window="confirmerSuppression = false">
        <div class="lb-modal" x-on:click.outside="confirmerSuppression = false">
            <h3 class="lb-h3" style="font-size:20px">Supprimer ce contact ?</h3>
            <p class="lb-muted" style="font-size:13.5px;margin-top:8px">
                Cette action est définitive.
                @if ($contact->estEntreprise() && $contact->personnes->isNotEmpty())
                    Les {{ $contact->personnes->count() }} personne(s) rattachée(s) ne seront pas supprimées : elles seront détachées de cette entreprise.
                @endif
            </p>
            <div class="flex justify-end gap-3 mt-5">
                <button type="button" x-on:click="confirmerSuppression = false" class="lb-btn lb-btn-ghost">Annuler</button>
                <button type="button" wire:click="supprimer" class="lb-btn lb-btn-danger">Supprimer définitivement</button>
            </div>
        </div>
    </div>

</div>
