<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'Laurence B.') }}</title>

        {{-- Favicon (monogramme « LB » or & encre) --}}
        <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
        <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
        <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon-32x32.png') }}">
        <link rel="icon" type="image/png" sizes="16x16" href="{{ asset('favicon-16x16.png') }}">
        <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">

        {{-- Applique le thème enregistré avant le rendu (évite le clignotement) --}}
        <script>
            (function () {
                try {
                    var t = localStorage.getItem('theme');
                    if (t) document.documentElement.setAttribute('data-theme', t);
                } catch (e) {}
            })();
        </script>

        {{-- Polices : Cormorant Garamond (titres) + Figtree (corps) --}}
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;600&family=Figtree:wght@400;500;600&display=swap" rel="stylesheet">

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans antialiased">
        <div class="lb-shell" x-data="{ menu: false }" @keydown.escape.window="menu = false">
            {{-- Barre supérieure (mobile uniquement) --}}
            <header class="lb-topbar">
                <button type="button" class="lb-burger" @click="menu = true" aria-label="Ouvrir le menu">
                    <svg viewBox="0 0 24 24"><path d="M3 6h18M3 12h18M3 18h18"/></svg>
                </button>
                <a href="{{ route('dashboard') }}" class="lb-brand" wire:navigate style="gap:9px" @click="menu = false">
                    <img src="{{ asset('images/prana-vidya-logo-epais-transparent.png') }}" alt="" class="tb-logo">
                    <span class="tb-name">Laurence B.</span>
                </a>
            </header>

            {{-- Voile derrière le tiroir (mobile) --}}
            <button type="button" class="lb-backdrop" x-show="menu" x-transition.opacity x-cloak @click="menu = false" aria-label="Fermer le menu"></button>

            {{-- Barre latérale (logo unique en tête) --}}
            <aside class="lb-side" :class="{ 'open': menu }" @click="menu = false">
                <a href="{{ route('dashboard') }}" class="lb-brand" wire:navigate>
                    <img src="{{ asset('images/prana-vidya-logo-epais-transparent.png') }}" alt="Logo Laurence B.">
                    <span>
                        <span class="name">Laurence B.</span>
                        <span class="sub" style="display:block">Carnet de relations</span>
                    </span>
                </a>

                <nav class="lb-nav">
                    <a href="{{ route('dashboard') }}" class="{{ request()->routeIs('dashboard') ? 'active' : '' }}" wire:navigate>
                        <svg viewBox="0 0 24 24"><path d="M3 12l9-8 9 8"/><path d="M5 10v10h14V10"/></svg>
                        Accueil
                    </a>
                    <a href="{{ route('contacts.index') }}" class="{{ request()->routeIs('contacts.*') ? 'active' : '' }}" wire:navigate>
                        <svg viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"/><path d="M4 20a8 8 0 0 1 16 0"/></svg>
                        Contacts
                    </a>
                    <a href="{{ route('pipeline.index') }}" class="{{ request()->routeIs('pipeline.*') ? 'active' : '' }}" wire:navigate>
                        <svg viewBox="0 0 24 24"><path d="M4 5h16M4 12h10M4 19h6"/></svg>
                        Pipeline
                    </a>
                    <a href="{{ route('activites.index') }}" class="{{ request()->routeIs('activites.*') ? 'active' : '' }}" wire:navigate>
                        <svg viewBox="0 0 24 24"><path d="M9 11l3 3 8-8"/><path d="M20 12v6a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h9"/></svg>
                        Activités
                    </a>
                    <a href="{{ route('sessions.index') }}" class="{{ request()->routeIs('sessions.*') ? 'active' : '' }}" wire:navigate>
                        <svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="17" rx="2"/><path d="M3 9h18M8 2v4M16 2v4"/></svg>
                        Sessions
                    </a>
                    <a href="{{ route('assistant.brief') }}" class="{{ request()->routeIs('assistant.*') ? 'active' : '' }}" wire:navigate>
                        <svg viewBox="0 0 24 24"><path d="M12 3l1.9 5.2L19 10l-5.1 1.8L12 17l-1.9-5.2L5 10l5.1-1.8z"/></svg>
                        Assistant
                    </a>
                    <a href="{{ route('prospection.index') }}" class="{{ request()->routeIs('prospection.*') ? 'active' : '' }}" wire:navigate>
                        <svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg>
                        Prospection
                    </a>
                    <a href="{{ route('newsletters.index') }}" class="{{ request()->routeIs('newsletters.*') ? 'active' : '' }}" wire:navigate>
                        <svg viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>
                        Newsletter
                    </a>
                    <a href="{{ route('etiquettes.index') }}" class="{{ request()->routeIs('etiquettes.*') ? 'active' : '' }}" wire:navigate>
                        <svg viewBox="0 0 24 24"><path d="M20.6 13.4 12 22l-8-8V4h10z"/><circle cx="8.5" cy="8.5" r="1.2"/></svg>
                        Étiquettes
                    </a>
                    <a href="{{ route('organisation.index') }}" class="{{ request()->routeIs('organisation.*') ? 'active' : '' }}" wire:navigate>
                        <svg viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg>
                        Organisation
                    </a>
                    <a href="{{ route('reglages.assistant') }}" class="{{ request()->routeIs('reglages.*') ? 'active' : '' }}" wire:navigate>
                        <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
                        Réglages
                    </a>
                </nav>

                <div class="lb-side-foot">
                    <button type="button" class="lb-btn lb-btn-ghost" onclick="window.lbToggleTheme()" style="justify-content:center">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg>
                        <span data-theme-label>Mode sombre</span>
                    </button>

                    <div class="lb-usercard">
                        <span class="lb-av lb-av-34 lb-av-gold">{{ strtoupper(substr(auth()->user()->name ?? 'L', 0, 1)) }}</span>
                        <div style="min-width:0;flex:1">
                            <div style="font-weight:600;font-size:13px" class="lb-truncate">{{ auth()->user()->name ?? '' }}</div>
                            <a href="{{ route('profile') }}" class="lb-muted" style="font-size:11.5px;text-decoration:none" wire:navigate>Mon compte</a>
                        </div>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="lb-iconbtn" title="Se déconnecter" aria-label="Se déconnecter">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/></svg>
                            </button>
                        </form>
                    </div>
                </div>
            </aside>

            {{-- Contenu de la page --}}
            <main class="lb-main">
                {{ $slot }}
            </main>
        </div>

        <script>
            window.lbToggleTheme = function () {
                var root = document.documentElement;
                var cur = root.getAttribute('data-theme');
                if (!cur) {
                    cur = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
                }
                var next = cur === 'dark' ? 'light' : 'dark';
                root.setAttribute('data-theme', next);
                try { localStorage.setItem('theme', next); } catch (e) {}
                document.querySelectorAll('[data-theme-label]').forEach(function (el) {
                    el.textContent = next === 'dark' ? 'Mode clair' : 'Mode sombre';
                });
            };
            (function () {
                var root = document.documentElement;
                var cur = root.getAttribute('data-theme') || (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
                document.querySelectorAll('[data-theme-label]').forEach(function (el) {
                    el.textContent = cur === 'dark' ? 'Mode clair' : 'Mode sombre';
                });
            })();
        </script>
    </body>
</html>
