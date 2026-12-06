<div>
    <a href="{{ route('reglages.assistant') }}" class="lb-muted" style="font-size:13px;text-decoration:none" wire:navigate>← Retour aux réglages</a>

    <div class="mt-4">
        <div class="lb-eyebrow">Réglages</div>
        <h1 class="lb-h1">Newsletter</h1>
    </div>

    @if (session('message'))
        <div class="lb-alert lb-alert-success mt-4">{{ session('message') }}</div>
    @endif

    <div class="flex flex-wrap items-center gap-2 mt-4">
        <a href="{{ route('contacts.index', ['newsletter' => 'abonnes']) }}" wire:navigate class="lb-pill" style="text-decoration:none">{{ $abonnes }} abonné(s) →</a>
        <span class="lb-pill">{{ $desinscrits }} désinscrit(s)</span>
    </div>

    <div class="flex flex-wrap gap-2 mt-4">
        <a href="{{ route('newsletters.index') }}" wire:navigate class="lb-btn lb-btn-primary">✉️ Écrire une newsletter →</a>
    </div>

    {{-- Identité commune à toutes les newsletters --}}
    <div class="lb-card mt-4" style="padding:18px;max-width:760px">
        <div class="lb-label">Identité de la newsletter</div>
        <div class="grid gap-4 mt-2" style="grid-template-columns:repeat(auto-fit,minmax(15rem,1fr))">
            <div>
                <label for="expediteur" class="lb-label" style="font-weight:500;color:var(--text-muted)">Nom de l'expéditeur</label>
                <input id="expediteur" type="text" wire:model="expediteur" class="lb-field" style="margin-top:4px">
                @error('expediteur') <div class="lb-error">{{ $message }}</div> @enderror
            </div>
            <div>
                <label for="boiteId" class="lb-label" style="font-weight:500;color:var(--text-muted)">Boîte d'envoi</label>
                <select id="boiteId" wire:model="boiteId" class="lb-field" style="margin-top:4px">
                    <option value="">— Choisir —</option>
                    @foreach ($boites as $b)
                        <option value="{{ $b->id }}">{{ $b->email }}</option>
                    @endforeach
                </select>
                @error('boiteId') <div class="lb-error">{{ $message }}</div> @enderror
            </div>
            <div>
                <label for="logo" class="lb-label" style="font-weight:500;color:var(--text-muted)">Logo (en haut)</label>
                @if ($logo)
                    <img src="{{ $logo->temporaryUrl() }}" alt="" style="height:56px;margin-top:4px">
                @elseif ($p->newsletter_logo)
                    <img src="{{ route('newsletter.image', basename($p->newsletter_logo)) }}" alt="Logo actuel" style="height:56px;margin-top:4px">
                @endif
                <input id="logo" type="file" wire:model="logo" accept="image/png,image/jpeg" class="lb-field" style="margin-top:4px">
                @error('logo') <div class="lb-error">{{ $message }}</div> @enderror
            </div>
            <div>
                <label for="photo" class="lb-label" style="font-weight:500;color:var(--text-muted)">Ta photo (signature)</label>
                @if ($photo)
                    <img src="{{ $photo->temporaryUrl() }}" alt="" style="height:56px;width:56px;object-fit:cover;border-radius:50%;margin-top:4px">
                @elseif ($p->newsletter_photo)
                    <img src="{{ route('newsletter.image', basename($p->newsletter_photo)) }}" alt="Photo actuelle" style="height:56px;width:56px;object-fit:cover;border-radius:50%;margin-top:4px">
                @endif
                <input id="photo" type="file" wire:model="photo" accept="image/png,image/jpeg" class="lb-field" style="margin-top:4px">
                @error('photo') <div class="lb-error">{{ $message }}</div> @enderror
            </div>
            <div>
                <label for="signature" class="lb-label" style="font-weight:500;color:var(--text-muted)">Signature</label>
                <textarea id="signature" wire:model="signature" rows="3" class="lb-field" style="margin-top:4px"></textarea>
            </div>
            <div>
                <label for="adresse" class="lb-label" style="font-weight:500;color:var(--text-muted)">Adresse (bas du mail, facultatif)</label>
                <input id="adresse" type="text" wire:model="adresse" class="lb-field" style="margin-top:4px" placeholder="Home Harmony · Braine-l'Alleud, Belgique">
                <label for="limiteJour" class="lb-label" style="font-weight:500;color:var(--text-muted);margin-top:10px">Envois de newsletter par jour (au plus)</label>
                <input id="limiteJour" type="number" min="1" max="1000" wire:model="limiteJour" class="lb-field" style="margin-top:4px;max-width:8rem">
                <p class="lb-muted" style="font-size:11.5px;margin-top:4px">Ta boîte gratuite Hostinger envoie 100 mails par 24 h, tout compris : 70 laisse de la place à tes mails de tous les jours.</p>
            </div>
        </div>
        <button type="button" wire:click="enregistrerIdentite" class="lb-btn lb-btn-primary" style="margin-top:12px" wire:loading.attr="disabled" wire:target="enregistrerIdentite,logo,photo">Enregistrer</button>
    </div>

    <div class="lb-card mt-4" style="padding:18px;max-width:760px">
        <div class="lb-label">Les inscriptions arrivent dans le CRM par trois chemins</div>
        <ul class="lb-muted" style="font-size:13px;margin:6px 0 0 18px;list-style:disc;display:flex;flex-direction:column;gap:4px">
            <li><b>Le formulaire de ton site</b> (Kadence), grâce à l'adresse ci-dessous.</li>
            <li><b>Le lien « S'inscrire à la newsletter »</b>, ajouté tout seul au bas des mails de prospection et de relance : la personne confirme d'un clic.</li>
            <li><b>À la main</b>, sur la fiche d'un contact (carte « Newsletter »), en notant comment il a donné son accord.</li>
        </ul>
    </div>

    <div class="lb-card mt-4" style="padding:18px;max-width:760px" x-data="{ copie: false }">
        <div class="lb-label">Formulaire du site (Kadence Blocks Pro)</div>
        @if ($adresseWebhook)
            <div class="flex flex-wrap items-center gap-2" style="margin-top:6px">
                <code style="font-size:12px;word-break:break-all;flex:1;min-width:16rem">{{ $adresseWebhook }}</code>
                <button type="button" class="lb-btn lb-btn-ghost" style="padding:6px 12px;font-size:12.5px"
                        x-on:click="navigator.clipboard.writeText(@js($adresseWebhook)); copie = true; setTimeout(() => copie = false, 2000)">
                    <span x-show="!copie">Copier</span><span x-show="copie" x-cloak>Copié ✓</span>
                </button>
            </div>
            <button type="button" wire:click="generer" wire:confirm="Remplacer l'adresse ? L'ancienne cessera de fonctionner : il faudra coller la nouvelle dans Kadence."
                    class="lb-accent" style="font-size:12px;background:none;border:0;cursor:pointer;padding:0;margin-top:6px">Remplacer l'adresse</button>
        @else
            <button type="button" wire:click="generer" class="lb-btn lb-btn-primary" style="margin-top:8px">Créer l'adresse</button>
        @endif
        <ol class="lb-muted" style="font-size:12.5px;margin:10px 0 0 18px;list-style:decimal;display:flex;flex-direction:column;gap:3px">
            <li>Dans WordPress, ouvre la page qui contient le formulaire d'inscription (bloc « Advanced Form » de Kadence).</li>
            <li>Sélectionne le formulaire, puis dans ses réglages : <b>Actions after submit</b> → ajoute <b>Webhook</b>.</li>
            <li>Dans <b>Webhook settings</b>, colle l'adresse ci-dessus. Garde l'action « Email » si tu veux toujours recevoir un mail à chaque inscription.</li>
            <li>Mets à jour la page, puis inscris-toi toi-même pour tester : tu dois apparaître dans les abonnés ci-dessous.</li>
        </ol>
        <p class="lb-muted" style="font-size:12px;margin-top:6px">Le CRM reconnaît tout seul les champs e-mail, prénom et nom. Une personne déjà dans ton carnet n'est pas recréée : elle est simplement marquée abonnée.</p>
    </div>

    <div class="lb-card mt-4" style="padding:18px;max-width:760px">
        <div class="lb-label">Dernières inscriptions</div>
        @forelse ($recents as $c)
            <div class="flex items-center gap-2" style="font-size:13px;margin-top:6px">
                <span class="lb-muted" style="width:6.5rem;flex:none">{{ $c->newsletter_inscrit_le->format('d/m/Y') }}</span>
                <a href="{{ route('contacts.fiche', $c) }}" wire:navigate style="color:var(--accent);flex:1">{{ $c->nomComplet() }}</a>
                <span class="lb-muted" style="font-size:12px">{{ $c->newsletter_source }}</span>
            </div>
        @empty
            <p class="lb-muted" style="font-size:12.5px;margin-top:6px">Aucun abonné pour l'instant.</p>
        @endforelse
    </div>
</div>
