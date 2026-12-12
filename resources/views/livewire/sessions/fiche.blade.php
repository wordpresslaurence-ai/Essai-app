<div>
    <a href="{{ route('sessions.index') }}" class="lb-muted" style="font-size:13px;text-decoration:none" wire:navigate>← Retour aux sessions</a>

    @if (session('message'))
        <div class="lb-alert lb-alert-success mt-4">{{ session('message') }}</div>
    @endif

    <div class="flex flex-wrap items-start justify-between gap-4 mt-4">
        <div style="min-width:0">
            <h1 class="lb-h1" style="font-size:28px">{{ $seance->titre }}</h1>
            <div class="flex flex-wrap items-center gap-x-4 gap-y-1 mt-2" style="font-size:13px;color:var(--text-muted)">
                @if ($seance->categorie)
                    <span><span class="lb-dot" style="background:{{ $seance->categorie->couleur ?: 'var(--mint)' }}"></span> {{ $seance->categorie->libelleComplet() }}</span>
                @endif
                @if ($seance->date_debut)
                    <span>📅 {{ $seance->date_debut->translatedFormat('d/m/Y') }}{{ $seance->date_debut->format('H:i') !== '00:00' ? ' · '.$seance->date_debut->format('H:i') : '' }}</span>
                @endif
                @if ($seance->lieu)
                    <span>📍 {{ $seance->lieu }}</span>
                @endif
                @if ($seance->lieuContact)
                    <span>🏛️
                        <a href="{{ route('contacts.fiche', $seance->lieuContact) }}" wire:navigate style="color:var(--accent);font-weight:600;text-decoration:none">{{ $seance->lieuContact->nomComplet() }}</a>@if (filled($seance->lieuContact->adresse_ville)) · {{ $seance->lieuContact->adresse_ville }}@endif
                    </span>
                @endif
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('sessions.invitations', $seance) }}" class="lb-btn lb-btn-ghost" wire:navigate>Inviter</a>
            @if ($seance->canal_telegram_id)
                <a href="{{ route('sessions.acces', $seance) }}" class="lb-btn lb-btn-ghost" wire:navigate>Accès Telegram</a>
                <a href="{{ route('sessions.contenu', $seance) }}" class="lb-btn lb-btn-ghost" wire:navigate>Calendrier de contenu</a>
            @endif
            <a href="{{ route('sessions.dates', $seance) }}" class="lb-btn lb-btn-ghost" wire:navigate>Dates et présences</a>
            <a href="{{ route('sessions.message', $seance) }}" class="lb-btn lb-btn-ghost" wire:navigate>💬 Message aux inscrits</a>
            <a href="{{ route('sessions.suivi', $seance) }}" class="lb-btn lb-btn-ghost" wire:navigate>Suivi après la séance</a>
            <a href="{{ route('sessions.paiements', $seance) }}" class="lb-btn lb-btn-ghost" wire:navigate>Paiements</a>
            <a href="{{ route('sessions.avis', $seance) }}" class="lb-btn lb-btn-ghost" wire:navigate>Demander un avis</a>
            <a href="{{ route('sessions.creer', ['dupliquer' => $seance->id]) }}" class="lb-btn lb-btn-ghost" wire:navigate>Dupliquer</a>
            <a href="{{ route('sessions.modifier', $seance) }}" class="lb-btn lb-btn-primary" wire:navigate>Modifier</a>
        </div>
    </div>

    {{-- Compteur de places --}}
    <div class="lb-card mt-5" style="padding:16px 20px">
        <span style="font-size:22px;font-weight:600;color:var(--ink)">{{ $confirmes->count() }}@if ($seance->capacite)<span class="lb-muted" style="font-size:16px"> / {{ $seance->capacite }}</span>@endif</span>
        <span class="lb-muted"> confirmé(s)</span>
        @if ($seance->capacite)
            <span class="lb-tag" style="margin-left:10px;{{ $confirmes->count() >= $seance->capacite ? 'background:var(--terra-tint);color:var(--terra)' : 'background:var(--mint-tint);color:var(--mint-deep)' }}">
                {{ $confirmes->count() >= $seance->capacite ? 'Complet' : max(0, $seance->capacite - $confirmes->count()).' place(s) restante(s)' }}
            </span>
        @endif
        @if ($enAttente->isNotEmpty())
            <span class="lb-tag" style="margin-left:6px;background:var(--gold-tint);color:var(--accent)">{{ $enAttente->count() }} en attente</span>
        @endif
    </div>

    {{-- Dates du cycle --}}
    @if ($dates->count() > 1 || $dates->contains(fn ($d) => filled($d->lien_visio)))
        <div class="lb-card mt-4" style="padding:16px 20px">
            <div class="flex items-center justify-between gap-3">
                <div class="lb-label" style="margin:0">{{ $dates->count() > 1 ? 'Cycle de '.$dates->count().' dates' : 'Séance en ligne' }}</div>
                <a href="{{ route('sessions.dates', $seance) }}" class="lb-accent" style="font-size:12.5px;font-weight:600;text-decoration:none" wire:navigate>Présences, rappels, enregistrements →</a>
            </div>
            <ul style="margin:8px 0 0;padding:0;list-style:none;font-size:13.5px">
                @foreach ($dates as $d)
                    <li style="padding:3px 0;{{ $d->date_debut->isPast() ? 'color:var(--text-muted)' : 'color:var(--ink)' }}">
                        {{ ucfirst($d->libelle()) }}
                        @if (filled($d->lien_visio)) · <a href="{{ $d->lien_visio }}" target="_blank" rel="noopener noreferrer" class="lb-accent" style="font-weight:600">lien de visio</a>@else · <span class="lb-muted">pas de lien de visio</span>@endif
                        @if (filled($d->lien_enregistrement)) · <a href="{{ $d->lien_enregistrement }}" target="_blank" rel="noopener noreferrer" class="lb-accent" style="font-weight:600">enregistrement</a>@endif
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Inscrire un contact --}}
    @if ($seance->inscriptionsCloses() && ! $forcerInscription)
        <div class="lb-card mt-4 flex flex-wrap items-center justify-between gap-3" style="padding:16px">
            <span class="lb-muted" style="font-size:13.5px">{{ $seance->limite_entree ? 'La date limite d’entrée est passée' : 'Le cycle a commencé' }} : les inscriptions sont closes.</span>
            <button type="button" wire:click="$set('forcerInscription', true)" class="lb-btn lb-btn-ghost" style="padding:7px 13px;font-size:12.5px">Inscrire quand même quelqu'un</button>
        </div>
    @else
    <form wire:submit="inscrire" class="lb-card mt-4 flex flex-wrap items-end gap-3" style="padding:16px">
        <div style="flex:1;min-width:14rem">
            <label for="contactAInscrire" class="lb-label">Inscrire un contact</label>
            <input type="search" wire:model.live.debounce.300ms="rechercheContact" class="lb-field"
                   placeholder="Rechercher un contact (nom, prénom, e-mail)…" aria-label="Rechercher un contact" style="margin-bottom:6px">
            <select id="contactAInscrire" wire:model="contactAInscrire" class="lb-field">
                <option value="">{{ $rechercheContact !== '' ? '— '.$contactsDispo->count().' résultat(s) —' : '— Choisir un contact —' }}</option>
                @foreach ($contactsDispo as $c)
                    <option value="{{ $c->id }}">{{ $c->nomComplet() }}</option>
                @endforeach
            </select>
            @error('contactAInscrire') <p class="lb-error">{{ $message }}</p> @enderror
        </div>
        <button type="submit" class="lb-btn lb-btn-primary">Inscrire</button>
    </form>
    @endif
    @if ($seance->capacite && $confirmes->count() >= $seance->capacite)
        <p class="lb-muted" style="font-size:12.5px;margin-top:6px">La session est complète : les nouvelles inscriptions iront en liste d'attente.</p>
    @endif

    {{-- Réservations du site reçues avant la création de la session --}}
    @if ($reservationsEnAttente->isNotEmpty())
        <div class="lb-alert mt-6 flex flex-wrap items-center justify-between gap-3" style="background:var(--gold-tint);color:var(--ink)">
            <span>
                {{ $reservationsEnAttente->count() }} réservation(s) du site pour ce jour, reçue(s) avant la création de la session :
                {{ $reservationsEnAttente->map(fn ($l) => $l['ligne']->contact?->nomComplet())->filter()->join(', ') }}.
            </span>
            <button type="button" wire:click="rattacherReservations" class="lb-btn lb-btn-primary" style="padding:7px 13px;font-size:12.5px">Les inscrire</button>
        </div>
    @endif

    {{-- Confirmés --}}
    <h3 class="lb-h3 mt-6" style="font-size:18px">Confirmés</h3>
    <div class="lb-people mt-3">
        @forelse ($confirmes as $ins)
            <div class="lb-prow" wire:key="c-{{ $ins->id }}">
                <span class="lb-tag" style="background:var(--mint-tint);color:var(--mint-deep)">Confirmé</span>
                <a href="{{ route('contacts.fiche', $ins->contact) }}" wire:navigate style="min-width:0;flex:1;text-decoration:none;color:inherit">
                    <div class="nm lb-truncate">{{ $ins->contact->nomComplet() }}</div>
                </a>
                <div style="margin-left:auto" class="flex items-center gap-3">
                    @php $wa = $derniersWhatsapp[$ins->contact_id] ?? null; @endphp
                    <a href="{{ route('contacts.fiche', $ins->contact) }}#whatsapp" wire:navigate class="lb-muted" style="font-size:12px;white-space:nowrap;text-decoration:none"
                       title="{{ $wa ? 'Dernier message WhatsApp ('.$wa['source'].') le '.$wa['date']->format('d/m/Y') : 'Aucun message WhatsApp noté ni importé pour ce contact' }}">💬 {{ $wa ? $wa['date']->format('d/m/Y') : '—' }}</a>
                    <button type="button" wire:click="desinscrire({{ $ins->id }})" wire:confirm="Retirer cette inscription ?"
                            class="lb-btn lb-btn-ghost" style="padding:6px 11px;font-size:12px">Désinscrire</button>
                </div>
            </div>
        @empty
            <div class="lb-placeholder">Aucun inscrit confirmé.</div>
        @endforelse
    </div>

    {{-- Liste d'attente --}}
    @if ($enAttente->isNotEmpty())
        <h3 class="lb-h3 mt-6" style="font-size:18px">Liste d'attente</h3>
        <div class="lb-people mt-3">
            @foreach ($enAttente as $i => $ins)
                <div class="lb-prow" wire:key="a-{{ $ins->id }}">
                    <span class="lb-tag" style="background:var(--gold-tint);color:var(--accent)">{{ $i + 1 }}ᵉ</span>
                    <a href="{{ route('contacts.fiche', $ins->contact) }}" wire:navigate style="min-width:0;flex:1;text-decoration:none;color:inherit">
                        <div class="nm lb-truncate">{{ $ins->contact->nomComplet() }}</div>
                    </a>
                    <div style="margin-left:auto" class="flex items-center gap-2">
                        @php $wa = $derniersWhatsapp[$ins->contact_id] ?? null; @endphp
                        <a href="{{ route('contacts.fiche', $ins->contact) }}#whatsapp" wire:navigate class="lb-muted" style="font-size:12px;white-space:nowrap;text-decoration:none"
                           title="{{ $wa ? 'Dernier message WhatsApp ('.$wa['source'].') le '.$wa['date']->format('d/m/Y') : 'Aucun message WhatsApp noté ni importé pour ce contact' }}">💬 {{ $wa ? $wa['date']->format('d/m/Y') : '—' }}</a>
                        <button type="button" wire:click="promouvoir({{ $ins->id }})"
                                class="lb-btn lb-btn-primary" style="padding:6px 11px;font-size:12px">Promouvoir</button>
                        <button type="button" wire:click="desinscrire({{ $ins->id }})" wire:confirm="Retirer cette inscription ?"
                                class="lb-btn lb-btn-ghost" style="padding:6px 11px;font-size:12px">Retirer</button>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>
