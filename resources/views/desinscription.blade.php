<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Désinscription</title>
    <style>
        :root { --bg:#F5F6FA; --card:#FFFFFF; --text:#1E2235; --muted:#5E6478; --accent:#4B4A9C; }
        @media (prefers-color-scheme: dark) { :root { --bg:#14182A; --card:#1E2338; --text:#ECEEF6; --muted:#A3A9C0; --accent:#A9A6F0; } }
        body { margin:0; background:var(--bg); color:var(--text); font:16px/1.55 system-ui, -apple-system, "Segoe UI", sans-serif; }
        main { max-width:32rem; margin:12vh auto 0; padding:0 16px; }
        .carte { background:var(--card); border-radius:18px; padding:28px 26px; box-shadow:0 6px 24px rgba(20,24,42,.08); }
        h1 { font-size:22px; margin:0 0 10px; }
        p { margin:0 0 14px; color:var(--muted); }
        button { background:var(--accent); color:#fff; border:0; border-radius:999px; padding:11px 22px; font-size:15px; font-weight:600; cursor:pointer; }
        button:focus-visible { outline:3px solid var(--accent); outline-offset:3px; }
    </style>
</head>
<body>
<main>
    <div class="carte">
        @if ($fait || $contact->desinscrit_le)
            <h1>C'est noté.</h1>
            <p>Vous ne recevrez plus de messages de ma part. Merci de me l'avoir dit, et belle continuation.</p>
            <p>Laurence</p>
        @else
            <h1>Ne plus recevoir mes messages ?</h1>
            <p>Confirmez, et je ne vous écrirai plus.</p>
            <form method="POST" action="{{ route('desinscription.confirmer', $jeton) }}">
                @csrf
                <button type="submit">Confirmer la désinscription</button>
            </form>
        @endif
    </div>
</main>
</body>
</html>
