<div>
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="lb-h1">Brief du matin</h1>
            <p class="lb-muted" style="font-size:13px;margin-top:2px">Ce qu'il faut suivre aujourd'hui.</p>
        </div>
        <div class="flex items-center gap-3">
            <a href="{{ route('mails.index') }}" class="lb-accent" style="font-size:13px;font-weight:600;text-decoration:none" wire:navigate>Voir tous les mails →</a>
            <button type="button" wire:click="synchroniser" class="lb-btn lb-btn-primary"
                    wire:loading.attr="disabled" wire:target="synchroniser">
                <span wire:loading.remove wire:target="synchroniser">Synchroniser mes mails</span>
                <span wire:loading wire:target="synchroniser">Synchronisation…</span>
            </button>
        </div>
    </div>

    {{-- Résumé « depuis hier » --}}
    <div class="lb-card mt-5" style="padding:14px 18px">
        <div style="font-size:11px;font-weight:700;color:var(--text-muted);text-transform:uppercase;letter-spacing:.06em">Depuis hier</div>
        <div class="flex flex-wrap" style="gap:26px;margin-top:10px">
            <a href="{{ route('mails.index', ['sens' => 'entrant']) }}" wire:navigate style="text-decoration:none">
                <div class="serif" style="font-size:26px;font-weight:600;color:var(--ink);line-height:1">{{ $digest['mailsRecents'] }}</div>
                <div class="lb-muted" style="font-size:12px;margin-top:3px">mail(s) reçu(s)</div>
            </a>
            <div>
                <div class="serif" style="font-size:26px;font-weight:600;color:{{ $digest['reponses'] ? 'var(--terra)' : 'var(--ink)' }};line-height:1">{{ $digest['reponses'] }}</div>
                <div class="lb-muted" style="font-size:12px;margin-top:3px">à répondre</div>
            </div>
            <a href="#a-relancer" style="text-decoration:none">
                <div class="serif" style="font-size:26px;font-weight:600;color:var(--ink);line-height:1">{{ $digest['relances'] }}</div>
                <div class="lb-muted" style="font-size:12px;margin-top:3px">mail(s) à relancer</div>
            </a>
            <a href="#stagnantes" style="text-decoration:none">
                <div class="serif" style="font-size:26px;font-weight:600;color:var(--ink);line-height:1">{{ $digest['stagnantes'] }}</div>
                <div class="lb-muted" style="font-size:12px;margin-top:3px">opportunité(s) qui stagnent</div>
            </a>
            <a href="{{ route('activites.index') }}" wire:navigate style="text-decoration:none">
                <div class="serif" style="font-size:26px;font-weight:600;color:var(--ink);line-height:1">{{ $digest['activites'] }}</div>
                <div class="lb-muted" style="font-size:12px;margin-top:3px">activité(s) du jour</div>
            </a>
            <a href="{{ route('activites.index') }}" wire:navigate style="text-decoration:none">
                <div class="serif" style="font-size:26px;font-weight:600;color:{{ $digest['prospects'] ? 'var(--accent)' : 'var(--ink)' }};line-height:1">{{ $digest['prospects'] }}</div>
                <div class="lb-muted" style="font-size:12px;margin-top:3px">prospect(s) à créer</div>
            </a>
        </div>
    </div>

    @if (session('message'))
        <div class="lb-alert lb-alert-success mt-5">{{ session('message') }}</div>
        @if (!empty($detailSync['imports']) || !empty($detailSync['prospects']))
            <div class="lb-card mt-3" style="padding:16px 18px">
                @if (!empty($detailSync['imports']))
                    <div style="font-size:12px;font-weight:700;color:var(--text-muted);text-transform:uppercase;letter-spacing:.06em">Mails rattachés</div>
                    <div class="lb-people mt-2">
                        @foreach ($detailSync['imports'] as $m)
                            <div class="lb-prow" style="padding:9px 12px">
                                <span class="lb-tag" style="font-size:10.5px;{{ $m['direction'] === 'sortant' ? 'background:var(--lav-tint,#efeafe);color:var(--lav)' : 'background:var(--mint-tint);color:var(--mint-deep)' }}">{{ $m['direction'] === 'sortant' ? '↗ Envoyé' : '↘ Reçu' }}</span>
                                <div style="min-width:0;flex:1">
                                    <div class="nm lb-truncate">{{ $m['nom'] }}</div>
                                    <div class="mt lb-truncate">{{ $m['objet'] }}</div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
                @if (!empty($detailSync['prospects']))
                    <div style="font-size:12px;font-weight:700;color:var(--text-muted);text-transform:uppercase;letter-spacing:.06em;margin-top:12px">Prospects à créer</div>
                    <div class="lb-people mt-2">
                        @foreach ($detailSync['prospects'] as $p)
                            <div class="lb-prow" style="padding:9px 12px">
                                <div style="min-width:0;flex:1">
                                    <div class="nm lb-truncate">{{ $p['adresse'] }}</div>
                                    <div class="mt lb-truncate">{{ $p['objet'] }}</div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        @endif
    @endif
    @if (session('erreur'))
        <div class="lb-alert lb-alert-danger mt-5">{{ session('erreur') }}</div>
    @endif

    {{-- Filtre par pôle (brique 009) --}}
    @if ($poles->isNotEmpty())
        <div class="flex items-center gap-2 mt-5">
            <label for="poleFiltre" class="lb-muted" style="font-size:12.5px">Pôle</label>
            <select id="poleFiltre" wire:model.live="poleFiltre" class="lb-field lb-select" style="width:auto;padding:7px 32px 7px 12px;font-size:13px">
                <option value="">Tous les pôles</option>
                @foreach ($poles as $pole)
                    <option value="{{ $pole->id }}">{{ $pole->nom }}</option>
                @endforeach
            </select>
        </div>
    @endif

    {{-- Questions reçues sur Telegram (brique 018) --}}
    @if ($questionsTelegram->isNotEmpty())
        <div class="flex flex-wrap items-center justify-between gap-2 mt-6">
            <h3 class="lb-h3" style="font-size:19px">Questions reçues sur Telegram</h3>
            <span class="lb-tag" style="background:var(--terra-tint);color:var(--terra)">{{ $questionsTelegram->count() }}</span>
        </div>
        <div class="lb-people mt-3">
            @foreach ($questionsTelegram as $ligne)
                <div class="lb-prow" wire:key="tg-{{ $ligne['contact']->id }}">
                    <span class="lb-tag" style="background:var(--lav-tint);color:var(--lav)">Telegram</span>
                    <a href="{{ route('contacts.fiche', $ligne['contact']) }}#telegram" style="min-width:0;flex:1;text-decoration:none;color:inherit">
                        <div class="nm lb-truncate">{{ $ligne['contact']->nomComplet() }}@if ($ligne['nombre'] > 1) <span class="lb-muted" style="font-weight:400">· {{ $ligne['nombre'] }} messages</span>@endif</div>
                        <div class="mt lb-truncate">{{ \Illuminate\Support\Str::limit($ligne['dernier']->apercu(), 120) }}</div>
                    </a>
                    <div style="margin-left:auto;display:flex;align-items:center;gap:10px;flex:none">
                        <span class="lb-muted" style="font-size:12px;white-space:nowrap">{{ $ligne['dernier']->created_at->translatedFormat('d/m à H:i') }}</span>
                        <a href="{{ route('contacts.fiche', $ligne['contact']) }}#telegram" class="lb-btn lb-btn-ghost" style="padding:6px 11px;font-size:12px;white-space:nowrap;text-decoration:none">Répondre</a>
                        <button type="button" wire:click="traiterTelegram({{ $ligne['contact']->id }})" title="Pas besoin de répondre"
                                class="lb-btn lb-btn-ghost" style="padding:6px 11px;font-size:12px;white-space:nowrap">✓ Vu</button>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    {{-- Abonnés qui décrochent (brique 020) --}}
    @if ($decrocheurs->isNotEmpty())
        <div class="flex flex-wrap items-center justify-between gap-2 mt-6">
            <h3 class="lb-h3" style="font-size:19px">Abonnés qui décrochent</h3>
            <span class="lb-tag" style="background:var(--gold-tint);color:var(--accent)">{{ $decrocheurs->count() }}</span>
        </div>
        <p class="lb-muted" style="font-size:12.5px;margin-top:2px">Aucune pratique faite ces {{ \App\Services\Telegram\Assiduite::JOURS }} derniers jours. Un petit mot personnel aide souvent à reprendre.</p>
        <div class="lb-people mt-3">
            @foreach ($decrocheurs as $ligne)
                @php $ins = $ligne['inscription']; @endphp
                <div class="lb-prow" wire:key="dec-{{ $ins->id }}">
                    <span class="lb-tag" style="background:var(--lav-tint);color:var(--lav)">Pratique</span>
                    <a href="{{ route('contacts.fiche', $ins->contact) }}" wire:navigate style="min-width:0;flex:1;text-decoration:none;color:inherit">
                        <div class="nm lb-truncate">{{ $ins->contact->nomComplet() }}</div>
                        <div class="mt lb-truncate">{{ $ins->seance->titre }} · {{ $ligne['derniere'] ? 'dernière pratique le '.\Illuminate\Support\Carbon::parse($ligne['derniere'])->format('d/m') : 'aucune pratique faite' }}</div>
                    </a>
                    <div style="margin-left:auto;display:flex;align-items:center;gap:10px;flex:none">
                        <a href="{{ route('contacts.fiche', $ins->contact) }}" class="lb-btn lb-btn-ghost" style="padding:6px 11px;font-size:12px;white-space:nowrap;text-decoration:none" wire:navigate>Écrire</a>
                        <button type="button" wire:click="vuAssiduite({{ $ins->id }})" title="Ne plus signaler pendant 10 jours"
                                class="lb-btn lb-btn-ghost" style="padding:6px 11px;font-size:12px;white-space:nowrap">✓ Vu</button>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    {{-- Contenu à préparer (brique 020) --}}
    @if ($contenusAPreparer->isNotEmpty())
        <div class="flex flex-wrap items-center justify-between gap-2 mt-6">
            <h3 class="lb-h3" style="font-size:19px">Contenu à préparer</h3>
            <span class="lb-tag" style="background:var(--gold-tint);color:var(--accent)">{{ $contenusAPreparer->count() }}</span>
        </div>
        <div class="lb-people mt-3">
            @foreach ($contenusAPreparer as $c)
                <div class="lb-prow" wire:key="cap-{{ $c->id }}">
                    <span class="lb-tag" style="{{ $c->date_prevue->isPast() && ! $c->date_prevue->isToday() ? 'background:var(--terra-tint);color:var(--terra)' : 'background:var(--gold-tint);color:var(--accent)' }}">{{ \App\Models\Contenu::FORMATS[$c->format] ?? $c->format }}</span>
                    <a href="{{ route('sessions.contenu', $c->seance) }}" wire:navigate style="min-width:0;flex:1;text-decoration:none;color:inherit">
                        <div class="nm lb-truncate">{{ $c->titre }}</div>
                        <div class="mt lb-truncate">{{ $c->seance->titre }} · {{ \App\Models\Contenu::STATUTS[$c->statut] }}</div>
                    </a>
                    <span class="lb-muted" style="font-size:12px;white-space:nowrap;margin-left:auto">{{ $c->date_prevue->translatedFormat('D j M') }}</span>
                </div>
            @endforeach
        </div>
    @endif

    {{-- Adresses e-mail invalides (avis de non-remise, domaine inexistant) --}}
    @if ($emailsInvalides->isNotEmpty())
        <div class="flex flex-wrap items-center justify-between gap-2 mt-6">
            <h3 class="lb-h3" style="font-size:19px">Adresses e-mail invalides</h3>
            <span class="lb-tag" style="background:var(--terra-tint);color:var(--terra)">{{ $emailsInvalides->count() }}</span>
        </div>
        <p class="lb-muted" style="font-size:12.5px;margin-top:4px">Cherche la bonne adresse (site, Google Maps, Instagram) et corrige la fiche, ou vide le champ e-mail.</p>
        <div class="lb-people mt-3">
            @foreach ($emailsInvalides as $c)
                <div class="lb-prow" wire:key="inval-{{ $c->id }}">
                    <span class="lb-tag" style="background:var(--terra-tint);color:var(--terra)">Non remis</span>
                    <a href="{{ route('contacts.fiche', $c) }}" wire:navigate style="min-width:0;flex:1;text-decoration:none;color:inherit">
                        <div class="nm lb-truncate">{{ $c->nomComplet() }} · {{ $c->email }}</div>
                        <div class="mt lb-truncate" title="{{ $c->email_invalide_raison }}">{{ $c->email_invalide_raison }}</div>
                    </a>
                    <div style="margin-left:auto;display:flex;align-items:center;gap:10px;flex:none">
                        <a href="{{ route('contacts.modifier', $c) }}" wire:navigate class="lb-btn lb-btn-ghost" style="padding:6px 11px;font-size:12px;text-decoration:none">Corriger</a>
                        <button type="button" wire:click="emailInvalideVu({{ $c->id }})" class="lb-btn lb-btn-ghost" style="padding:6px 11px;font-size:12px">✓ Vu</button>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    {{-- Désinscriptions : lien du mail (faites) et réponses « STOP » (à confirmer) --}}
    @if ($desinscriptions->isNotEmpty() || $stops->isNotEmpty())
        <div class="flex flex-wrap items-center justify-between gap-2 mt-6">
            <h3 class="lb-h3" style="font-size:19px">Désinscriptions</h3>
            <span class="lb-tag" style="background:var(--terra-tint);color:var(--terra)">{{ $desinscriptions->count() + $stops->count() }}</span>
        </div>
        <div class="lb-people mt-3">
            @foreach ($stops as $c)
                <div class="lb-prow" wire:key="stop-{{ $c->id }}">
                    <span class="lb-tag" style="background:var(--gold-tint);color:var(--accent)">« STOP » ?</span>
                    <a href="{{ route('contacts.fiche', $c) }}" wire:navigate style="min-width:0;flex:1;text-decoration:none;color:inherit">
                        <div class="nm lb-truncate">{{ $c->nomComplet() }}</div>
                        <div class="mt lb-truncate" title="{{ $c->stop_extrait }}">Réponse reçue : « {{ $c->stop_extrait }} »</div>
                    </a>
                    <div style="margin-left:auto;display:flex;align-items:center;gap:8px;flex:none">
                        <button type="button" wire:click="confirmerStop({{ $c->id }})" class="lb-btn lb-btn-primary" style="padding:6px 11px;font-size:12px"
                                title="Coche « Ne plus contacter » sur sa fiche">Ne plus contacter</button>
                        <button type="button" wire:click="ignorerStop({{ $c->id }})" class="lb-btn lb-btn-ghost" style="padding:6px 11px;font-size:12px"
                                title="Fausse alerte : la réponse ne demandait pas de désinscription">Ignorer</button>
                    </div>
                </div>
            @endforeach
            @foreach ($desinscriptions as $c)
                <div class="lb-prow" wire:key="desin-{{ $c->id }}">
                    <span class="lb-tag" style="background:var(--terra-tint);color:var(--terra)">Désinscrit</span>
                    <a href="{{ route('contacts.fiche', $c) }}" wire:navigate style="min-width:0;flex:1;text-decoration:none;color:inherit">
                        <div class="nm lb-truncate">{{ $c->nomComplet() }}</div>
                        <div class="mt lb-truncate">« Ne plus contacter » coché automatiquement</div>
                    </a>
                    <div style="margin-left:auto;display:flex;align-items:center;gap:10px;flex:none">
                        <span class="lb-muted" style="font-size:12px;white-space:nowrap">{{ $c->desinscrit_le->translatedFormat('d/m/Y') }}</span>
                        <button type="button" wire:click="desinscriptionVue({{ $c->id }})" class="lb-btn lb-btn-ghost" style="padding:6px 11px;font-size:12px">✓ Vu</button>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    {{-- Réponses dues (prioritaire) --}}
    <div class="flex flex-wrap items-center justify-between gap-2 mt-6">
        <h3 class="lb-h3" style="font-size:19px">Tu dois une réponse</h3>
        <div class="flex items-center gap-2">
            <label class="lb-muted" style="font-size:12px" title="Échéance des tâches « Répondre » créées ici">Échéance
                <input type="date" wire:model="echeanceReponse" class="lb-field" style="padding:5px 8px;font-size:12px;width:auto;display:inline-block;margin-left:4px">
            </label>
            <span class="lb-tag" style="background:var(--terra-tint);color:var(--terra)">{{ $reponsesDues->count() }}</span>
        </div>
    </div>
    <div class="lb-people mt-3">
        @forelse ($reponsesDues as $ligne)
            <div class="lb-prow" wire:key="rd-{{ $ligne['contact']->id }}">
                <span class="lb-tag" style="background:var(--lav-tint);color:var(--lav)">Reçu</span>
                <a href="{{ route('contacts.fiche', $ligne['contact']) }}" wire:navigate style="min-width:0;flex:1;text-decoration:none;color:inherit">
                    <div class="nm lb-truncate">{{ $ligne['contact']->nomComplet() }}</div>
                    <div class="mt lb-truncate">{{ $ligne['dernier']->objet ?: '(sans objet)' }}</div>
                </a>
                <div style="margin-left:auto;display:flex;align-items:center;gap:10px;flex:none">
                    <span class="lb-muted" style="font-size:12px;white-space:nowrap">{{ $ligne['dernier']->date_email?->translatedFormat('d/m/Y') }}</span>
                    @if (in_array($ligne['contact']->id, $dejaRepondre))
                        <span class="lb-muted" style="font-size:12px;white-space:nowrap" title="Une tâche « Répondre » existe déjà">✓ Activité</span>
                    @else
                        <button type="button" wire:click="creerActivite({{ $ligne['contact']->id }}, 'repondre')"
                                class="lb-btn lb-btn-ghost" style="padding:6px 11px;font-size:12px;white-space:nowrap">+ Activité</button>
                    @endif
                    <button type="button" wire:click="terminerConversation({{ $ligne['contact']->id }})"
                            wire:confirm="Conversation terminée avec ce contact ? Il sortira de cette liste jusqu'au prochain e-mail échangé."
                            title="Conversation terminée : ne plus proposer de relance jusqu'au prochain e-mail"
                            class="lb-btn lb-btn-ghost" style="padding:6px 11px;font-size:12px;white-space:nowrap">✓ Terminée</button>
                </div>
            </div>
        @empty
            <div class="lb-placeholder">Aucune réponse en attente. 🎉</div>
        @endforelse
    </div>

    {{-- À relancer --}}
    <div id="a-relancer" class="flex flex-wrap items-center justify-between gap-2 mt-6" style="scroll-margin-top:16px">
        <h3 class="lb-h3" style="font-size:19px">À relancer</h3>
        <div class="flex items-center gap-2">
            <label class="lb-muted" style="font-size:12px" title="Échéance des tâches « Relancer » créées ici">Échéance
                <input type="date" wire:model="echeanceRelance" class="lb-field" style="padding:5px 8px;font-size:12px;width:auto;display:inline-block;margin-left:4px">
            </label>
            <span class="lb-tag" style="background:var(--gold-tint);color:var(--accent)">{{ $aRelancer->count() }}</span>
        </div>
    </div>
    <div class="lb-people mt-3">
        @forelse ($aRelancer as $ligne)
            <div class="lb-prow" wire:key="ar-{{ $ligne['contact']->id }}">
                <span class="lb-tag" style="background:var(--mint-tint);color:var(--mint-deep)">Envoyé</span>
                <a href="{{ route('contacts.fiche', $ligne['contact']) }}" wire:navigate style="min-width:0;flex:1;text-decoration:none;color:inherit">
                    <div class="nm lb-truncate">{{ $ligne['contact']->nomComplet() }}</div>
                    <div class="mt lb-truncate">{{ $ligne['libelle'] }}</div>
                </a>
                <div style="margin-left:auto;display:flex;align-items:center;gap:10px;flex:none">
                    @if ($ligne['relances'] >= 1)
                        <span class="lb-tag" style="{{ $ligne['relances'] + 1 >= $relanceMax ? 'background:var(--terra-tint);color:var(--terra)' : 'background:var(--gold-tint);color:var(--accent)' }}"
                              title="{{ $ligne['envois'] }} messages envoyés sans réponse (premier mail compris)">
                            Déjà relancé {{ $ligne['relances'] }} fois{{ $ligne['relances'] + 1 >= $relanceMax ? ' · dernière relance' : '' }}
                        </span>
                    @else
                        <span class="lb-tag" style="background:var(--mint-tint);color:var(--mint-deep)" title="Seul le premier mail est parti">1re relance à faire</span>
                    @endif
                    <span class="lb-muted" style="font-size:12px;white-space:nowrap">{{ $ligne['date']?->translatedFormat('d/m/Y') }}</span>
                    @php $cid = $ligne['contact']->id; @endphp
                    @if ($ligne['contact']->numeroWhatsapp() && ! $ligne['contact']->sansWhatsapp())
                        <button type="button" wire:click="preparerWhatsapp({{ $cid }})"
                                title="Préparer un message WhatsApp (encart), envoyé par toi"
                                class="lb-btn lb-btn-ghost" style="padding:6px 11px;font-size:12px;white-space:nowrap">💬 WhatsApp</button>
                    @endif
                    @if ($ligne['contact']->emailInvalide())
                        <span class="lb-tag" style="background:var(--terra-tint);color:var(--terra)" title="{{ $ligne['contact']->email_invalide_raison }}">✉️ adresse invalide</span>
                    @elseif (filled($ligne['contact']->email))
                        <button type="button" wire:click="preparerMailRelance({{ $cid }})"
                                wire:loading.attr="disabled" wire:target="preparerMailRelance({{ $cid }})"
                                title="Mail de relance, écrit à partir du dernier mail envoyé"
                                class="lb-btn lb-btn-ghost" style="padding:6px 11px;font-size:12px;white-space:nowrap">
                            <span wire:loading.remove wire:target="preparerMailRelance({{ $cid }})">✉️ Mail</span>
                            <span wire:loading wire:target="preparerMailRelance({{ $cid }})">Rédaction…</span>
                        </button>
                    @endif
                    @if ($ligne['contact']->canauxVocal() !== [])
                        <button type="button" wire:click="preparerVocal({{ $cid }})"
                                wire:loading.attr="disabled" wire:target="preparerVocal({{ $cid }})"
                                title="Script d'un vocal de relance (Instagram, LinkedIn, WhatsApp), à partir du mail envoyé"
                                class="lb-btn lb-btn-ghost" style="padding:6px 11px;font-size:12px;white-space:nowrap">
                            <span wire:loading.remove wire:target="preparerVocal({{ $cid }})">🎙️ Vocal</span>
                            <span wire:loading wire:target="preparerVocal({{ $cid }})">Rédaction…</span>
                        </button>
                    @endif
                    @if (in_array($ligne['contact']->id, $dejaRelancer))
                        <span class="lb-muted" style="font-size:12px;white-space:nowrap" title="Une tâche « Relancer » existe déjà">✓ Activité</span>
                    @else
                        <button type="button" wire:click="creerActivite({{ $ligne['contact']->id }}, 'relancer')"
                                class="lb-btn lb-btn-ghost" style="padding:6px 11px;font-size:12px;white-space:nowrap">+ Activité</button>
                    @endif
                    <button type="button" wire:click="terminerConversation({{ $ligne['contact']->id }})"
                            wire:confirm="Conversation terminée avec ce contact ? Il sortira de cette liste jusqu'au prochain e-mail échangé."
                            title="Conversation terminée : ne plus proposer de relance jusqu'au prochain e-mail"
                            class="lb-btn lb-btn-ghost" style="padding:6px 11px;font-size:12px;white-space:nowrap">✓ Terminée</button>
                </div>
            </div>
            @if ($relanceContactId === $ligne['contact']->id)
                <div class="lb-card" wire:key="relance-{{ $ligne['contact']->id }}" style="padding:14px 16px;margin:6px 0 10px" x-data="{ copie: false, ouvertMessagerie: false }">
                    @if ($relanceErreur)
                        <div class="lb-alert lb-alert-danger" style="margin-bottom:8px">{{ $relanceErreur }}</div>
                    @endif

                    @if ($relanceMode === 'vocal' && $vocalTexte !== null)
                        <div class="lb-label" style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap">
                            <span>🎙️ Vocal de relance pour {{ $ligne['contact']->nomComplet() }} (environ 30 secondes)</span>
                            <button type="button" class="lb-accent" style="font-size:12px;font-weight:600;background:none;border:0;cursor:pointer"
                                    x-on:click="navigator.clipboard.writeText($refs.vocal.value); copie = true; setTimeout(() => copie = false, 2000)">
                                <span x-show="!copie">Copier</span>
                                <span x-show="copie" x-cloak>Copié ✓</span>
                            </button>
                        </div>
                        <textarea wire:model="vocalTexte" x-ref="vocal" rows="7" class="lb-field" style="margin-top:6px"></textarea>
                        <div class="flex flex-wrap items-center gap-2" style="margin-top:8px">
                            <span class="lb-muted" style="font-size:12px">Ouvrir pour enregistrer :</span>
                            @foreach ($ligne['contact']->canauxVocal() as $canal => $lien)
                                @if ($lien)
                                    <a href="{{ $lien }}" target="_blank" rel="noopener" class="lb-btn lb-btn-ghost" style="padding:6px 12px;font-size:12.5px">{{ $canal }}</a>
                                @else
                                    <span class="lb-muted" style="font-size:12px">{{ $canal }} (lien non noté sur la fiche)</span>
                                @endif
                            @endforeach
                        </div>
                        <div class="flex flex-wrap items-center gap-2" style="margin-top:10px;padding-top:10px;border-top:1px solid var(--border)">
                            <span class="lb-muted" style="font-size:12px">Une fois envoyé :</span>
                            @foreach (array_keys($ligne['contact']->canauxVocal()) as $canal)
                                @php $cleCanal = strtolower($canal); @endphp
                                <button type="button" wire:click="noterEnvoiManuel('{{ $cleCanal }}', true)" class="lb-btn lb-btn-ghost" style="padding:6px 12px;font-size:12.5px">✓ Vocal envoyé sur {{ $canal }}</button>
                            @endforeach
                        </div>
                        @if ($waNote)
                            <div class="lb-alert lb-alert-success" style="margin-top:8px;font-size:12.5px">{{ $waNote }}</div>
                        @endif
                        <p class="lb-muted" style="font-size:11.5px;margin-top:6px">
                            Lis-le une ou deux fois à voix haute, puis enregistre-le avec tes mots : un vocal un peu imparfait sonne plus vrai qu'un texte récité.
                        </p>
                    @elseif ($relanceMode === 'whatsapp')
                        <div class="lb-label">💬 WhatsApp pour {{ $ligne['contact']->nomComplet() }}</div>
                        <div style="margin-top:8px">
                            @include('livewire.partials.envoi-whatsapp', ['contact' => $ligne['contact'], 'encarts' => $encarts])
                        </div>
                    @elseif ($relanceMode === 'mail' && $mailCorps !== null)
                        <div class="lb-label">✉️ Mail de relance pour {{ $ligne['contact']->nomComplet() }}</div>
                        <label class="lb-label" style="font-weight:500;color:var(--text-muted);margin-top:8px">Objet</label>
                        <input type="text" wire:model="mailObjet" x-ref="objet" class="lb-field" style="margin-top:4px">
                        <div class="lb-label" style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-top:10px">
                            <span>Mail proposé</span>
                            <button type="button" class="lb-accent" style="font-size:12px;font-weight:600;background:none;border:0;cursor:pointer"
                                    x-on:click="navigator.clipboard.writeText('Objet : ' + $refs.objet.value + '\n\n' + window.texteBrut($refs.corps.value)); copie = true; setTimeout(() => copie = false, 2000)">
                                <span x-show="!copie">Copier</span>
                                <span x-show="copie" x-cloak>Copié ✓</span>
                            </button>
                        </div>
                        <textarea wire:model="mailCorps" x-ref="corps" rows="9" class="lb-field" style="margin-top:6px"></textarea>
                        <div class="flex flex-wrap items-center gap-2" style="margin-top:8px">
                            <button type="button" wire:click="deposerMailRelance" class="lb-btn lb-btn-primary" style="padding:7px 13px;font-size:12.5px"
                                    wire:loading.attr="disabled" wire:target="deposerMailRelance">
                                <span wire:loading.remove wire:target="deposerMailRelance">📥 Mettre dans mes brouillons (webmail)</span>
                                <span wire:loading wire:target="deposerMailRelance">Dépôt…</span>
                            </button>
                            <button type="button" class="lb-btn lb-btn-ghost" style="padding:7px 13px;font-size:12.5px"
                                    title="Copie le mail avec ses liens cliquables, puis ouvre ta messagerie : colle-le dans le corps du mail"
                                    x-on:click="window.copierAvecLiens($refs.corps.value).finally(() => { ouvertMessagerie = true; window.location.href = 'mailto:' + @js($ligne['contact']->email) + '?subject=' + encodeURIComponent($refs.objet.value) })">
                                ✉️ Ouvrir dans ma messagerie
                            </button>
                        </div>
                        <div x-show="ouvertMessagerie" x-cloak class="lb-alert lb-alert-success" style="margin-top:8px;font-size:12.5px">Le mail est copié avec ses liens cliquables : dans ta messagerie, clique dans le corps du mail puis colle-le (Ctrl+V, ou Cmd+V sur Mac).</div>
                        @if ($brouillonDepose)
                            <div class="lb-alert lb-alert-success" style="margin-top:8px">{{ $brouillonDepose }}</div>
                        @endif
                        <p class="lb-muted" style="font-size:11.5px;margin-top:6px">
                            Le brouillon est déposé dans la boîte d'où est parti ton dernier mail, adressé au contact. Rien n'est envoyé par le CRM.
                        </p>
                    @endif

                    <div style="display:flex;justify-content:flex-end;margin-top:8px">
                        <button type="button" wire:click="fermerRelance" class="lb-btn lb-btn-ghost" style="padding:6px 12px;font-size:12.5px">Fermer</button>
                    </div>
                </div>
            @endif
        @empty
            <div class="lb-placeholder">Rien à relancer pour l'instant.</div>
        @endforelse
    </div>

    {{-- Relancés le nombre maximum de fois, toujours sans réponse --}}
    @if ($sansReponse->isNotEmpty())
        <details class="mt-6">
            <summary class="lb-h3" style="font-size:17px;cursor:pointer">Sans réponse après {{ $relanceMax }} relance(s) <span class="lb-tag" style="background:var(--surface);color:var(--text-muted)">{{ $sansReponse->count() }}</span></summary>
            <p class="lb-muted" style="font-size:12.5px;margin-top:4px">Ils ne sont plus proposés dans « À relancer ». Ils y reviennent d'eux-mêmes s'ils répondent. « ✓ Terminée » les retire d'ici.</p>
            <div class="lb-people mt-2">
                @foreach ($sansReponse as $ligne)
                    <div class="lb-prow" wire:key="sr-{{ $ligne['contact']->id }}">
                        <a href="{{ route('contacts.fiche', $ligne['contact']) }}" wire:navigate style="min-width:0;flex:1;text-decoration:none;color:inherit">
                            <div class="nm lb-truncate">{{ $ligne['contact']->nomComplet() }}</div>
                            <div class="mt lb-truncate">{{ $ligne['libelle'] }} · relancé {{ $ligne['relances'] }} fois</div>
                        </a>
                        <span class="lb-muted" style="font-size:12px;white-space:nowrap">{{ $ligne['date']?->translatedFormat('d/m/Y') }}</span>
                        <button type="button" wire:click="terminerConversation({{ $ligne['contact']->id }})" class="lb-btn lb-btn-ghost" style="padding:6px 11px;font-size:12px;white-space:nowrap">✓ Terminée</button>
                    </div>
                @endforeach
            </div>
        </details>
    @endif

    {{-- Opportunités qui stagnent (règle : étape inchangée depuis 21 j) --}}
    <div id="stagnantes" class="flex flex-wrap items-center justify-between gap-2 mt-6" style="scroll-margin-top:16px">
        <h3 class="lb-h3" style="font-size:19px">Opportunités qui stagnent</h3>
        <span class="lb-tag" style="background:var(--gold-tint);color:var(--accent)">{{ $stagnantes->count() }}</span>
    </div>
    <div class="lb-people mt-3">
        @forelse ($stagnantes as $opp)
            <div class="lb-prow" wire:key="stag-{{ $opp->id }}">
                <span class="lb-dot" style="width:12px;height:12px;background:var(--{{ \App\Models\Opportunite::couleurEtape($opp->etape) }})"></span>
                <a href="{{ route('pipeline.modifier', $opp) }}" wire:navigate title="Ouvrir l'opportunité" style="min-width:0;flex:1;text-decoration:none;color:inherit">
                    <div class="nm lb-truncate">{{ $opp->titre }}</div>
                    <div class="mt lb-truncate">
                        {{ $opp->libelleEtape() }}@if ($opp->contact) · {{ $opp->contact->nomComplet() }}@endif
                        · <span style="color:var(--terra)">{{ $opp->joursDepuisChangement() }} j sans bouger</span>
                    </div>
                </a>
                <div style="margin-left:auto;flex:none">
                    @if (in_array($opp->id, $dejaOpp))
                        <span class="lb-muted" style="font-size:12px;white-space:nowrap" title="Une relance existe déjà">✓ Relance</span>
                    @else
                        <button type="button" wire:click="creerTacheOpportunite({{ $opp->id }})"
                                class="lb-btn lb-btn-ghost" style="padding:6px 11px;font-size:12px;white-space:nowrap">+ Relance</button>
                    @endif
                </div>
            </div>
        @empty
            <div class="lb-placeholder">Aucune opportunité à l'arrêt. 👌</div>
        @endforelse
    </div>

    {{-- Indécis à réveiller (règles : leads chauds sans suite + session passée) --}}
    <div class="flex flex-wrap items-center justify-between gap-2 mt-6">
        <h3 class="lb-h3" style="font-size:19px">À réveiller</h3>
        <span class="lb-tag" style="background:var(--lav-tint);color:var(--lav)">{{ $indecisChauds->count() + $indecisSessions->count() }}</span>
    </div>
    <div class="lb-people mt-3">
        @forelse ($indecisChauds as $c)
            <div class="lb-prow" wire:key="ic-{{ $c->id }}">
                <span class="lb-tag" style="background:var(--terra-tint);color:var(--terra)">Lead chaud</span>
                <a href="{{ route('contacts.fiche', $c) }}" wire:navigate style="min-width:0;flex:1;text-decoration:none;color:inherit">
                    <div class="nm lb-truncate">{{ $c->nomComplet() }}</div>
                    <div class="mt lb-truncate">Intéressé·e mais sans suite depuis un moment</div>
                </a>
                <div style="margin-left:auto;display:flex;align-items:center;gap:10px;flex:none">
                    @if (in_array($c->id, $dejaRelancer))
                        <span class="lb-muted" style="font-size:12px;white-space:nowrap">✓ Activité</span>
                    @else
                        <button type="button" wire:click="creerActivite({{ $c->id }}, 'relancer')"
                                class="lb-btn lb-btn-ghost" style="padding:6px 11px;font-size:12px;white-space:nowrap">+ Relance</button>
                    @endif
                    <button type="button" wire:click="terminerConversation({{ $c->id }})"
                            wire:confirm="Conversation terminée avec ce contact ? Il sortira de cette liste jusqu'au prochain e-mail échangé."
                            title="Conversation terminée : ne plus proposer de relance jusqu'au prochain e-mail"
                            class="lb-btn lb-btn-ghost" style="padding:6px 11px;font-size:12px;white-space:nowrap">✓ Terminée</button>
                </div>
            </div>
        @empty
        @endforelse

        @foreach ($indecisSessions as $c)
            <div class="lb-prow" wire:key="is-{{ $c->id }}">
                <span class="lb-tag" style="background:var(--mint-tint);color:var(--mint-deep)">Session passée</span>
                <a href="{{ route('contacts.fiche', $c) }}" wire:navigate style="min-width:0;flex:1;text-decoration:none;color:inherit">
                    <div class="nm lb-truncate">{{ $c->nomComplet() }}</div>
                    <div class="mt lb-truncate">Intéressé·e à une session passée, sans place à venir</div>
                </a>
                <div style="margin-left:auto;display:flex;align-items:center;gap:10px;flex:none">
                    @if (in_array($c->id, $dejaRelancer))
                        <span class="lb-muted" style="font-size:12px;white-space:nowrap">✓ Activité</span>
                    @else
                        <button type="button" wire:click="creerActivite({{ $c->id }}, 'relancer')"
                                class="lb-btn lb-btn-ghost" style="padding:6px 11px;font-size:12px;white-space:nowrap">+ Relance</button>
                    @endif
                    <button type="button" wire:click="terminerConversation({{ $c->id }})"
                            wire:confirm="Conversation terminée avec ce contact ? Il sortira de cette liste jusqu'au prochain e-mail échangé."
                            title="Conversation terminée : ne plus proposer de relance jusqu'au prochain e-mail"
                            class="lb-btn lb-btn-ghost" style="padding:6px 11px;font-size:12px;white-space:nowrap">✓ Terminée</button>
                </div>
            </div>
        @endforeach

        @if ($indecisChauds->isEmpty() && $indecisSessions->isEmpty())
            <div class="lb-placeholder">Personne à réveiller pour l'instant. 🌿</div>
        @endif
    </div>

    {{-- Suggestions du jour (IA, à la demande) --}}
    <div class="flex items-center justify-between mt-6">
        <h3 class="lb-h3" style="font-size:19px">Suggestions du jour</h3>
        <button type="button" wire:click="genererSuggestions" class="lb-btn lb-btn-ghost"
                style="padding:7px 13px;font-size:12.5px"
                wire:loading.attr="disabled" wire:target="genererSuggestions">
            <span wire:loading.remove wire:target="genererSuggestions">{{ $suggestionsChargees ? 'Actualiser' : 'Obtenir les suggestions' }}</span>
            <span wire:loading wire:target="genererSuggestions">L'assistant réfléchit…</span>
        </button>
    </div>

    @if ($suggestionsErreur)
        <div class="lb-alert lb-alert-danger mt-3">{{ $suggestionsErreur }}</div>
    @endif

    @if ($suggestionsChargees)
        <div class="lb-card-sm mt-3">
            @forelse ($suggestions as $s)
                <div style="display:flex;align-items:flex-start;gap:10px;{{ ! $loop->first ? 'margin-top:10px' : '' }}">
                    <span style="flex:none;font-size:15px;line-height:1.4">💡</span>
                    <span style="color:var(--text)">{{ $s }}</span>
                </div>
            @empty
                <p class="lb-muted" style="font-size:13px">Aucune suggestion particulière aujourd'hui.</p>
            @endforelse
        </div>
    @else
        <div class="lb-placeholder mt-3">Clique sur « Obtenir les suggestions » pour un conseil personnalisé (un appel à l'assistant).</div>
    @endif
</div>
