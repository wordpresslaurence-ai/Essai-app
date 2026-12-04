#!/usr/bin/env bash
#
# Mise à jour du CRM sur Hostinger (hébergement mutualisé « Cloud Startup »).
#
# Usage, en SSH :
#     bash ~/crm-app/deploy/update-hostinger.sh
#
# Pré-requis (déjà en place après le premier déploiement) :
#   - le code est cloné dans ~/crm-app (clé de déploiement GitHub configurée) ;
#   - Node est installé via nvm (~/.nvm) ;
#   - le .env est configuré (MySQL, APP_KEY, etc.) ;
#   - le sous-domaine mon-crm pointe (lien symbolique) vers ~/crm-app/public.
#
# Particularités Hostinger gérées ci-dessous :
#   - proc_open est désactivé  -> Composer tourne avec --no-scripts ;
#   - route:cache est volontairement évité (une route « closure » existe).

set -euo pipefail

# Se placer à la racine de l'application, quel que soit l'endroit d'appel.
cd "$(dirname "$0")/.."
echo "==> Application : $(pwd)"

echo "==> 1/6  Récupération du code (git pull)"
# « npm install » réécrit parfois package-lock.json sur le serveur (autre version
# de npm) : on remet la version du dépôt, sinon git refuse la mise à jour.
git checkout -- package-lock.json 2>/dev/null || true
git pull --ff-only

# Node n'est pas dans le PATH par défaut sur le mutualisé : on charge nvm.
export NVM_DIR="${NVM_DIR:-$HOME/.nvm}"
if [ -s "$NVM_DIR/nvm.sh" ]; then
    # nvm n'est pas écrit pour « set -eu » : s'il renvoie une erreur en se chargeant,
    # le script s'arrêtait en silence (avant les migrations). On le charge à part.
    set +eu
    # shellcheck disable=SC1091
    . "$NVM_DIR/nvm.sh" || echo "    (avertissement : nvm s'est chargé avec une erreur, on continue)"
    set -eu
fi
command -v npm >/dev/null || echo "    ⚠️ npm introuvable : la compilation des assets va échouer (vérifie nvm)."

echo "==> 2/6  Dépendances PHP (Composer, sans scripts car proc_open est désactivé)"
composer install --no-dev --optimize-autoloader --no-scripts

echo "==> 3/6  Compilation des assets (Vite / Tailwind)"
npm install
git checkout -- package-lock.json 2>/dev/null || true
npm run build

echo "==> 4/6  Migrations (additives : elles ne suppriment jamais de données)"
php artisan migrate --force

echo "==> 5/6  Caches : purge complète puis remise en cache (config + vues ; pas de route:cache)"
# optimize:clear vide TOUT (config, routes, vues, cache applicatif, vues compilées).
# Indispensable après une mise à jour : des caches périmés provoquent des bugs
# (p.ex. une ancienne APP_URL http -> redirection -> erreur 405 sur /livewire/update).
php artisan optimize:clear
php artisan config:cache
php artisan view:cache

echo "==> 6/6  Droits d'écriture (logs, cache)"
chmod -R 775 storage bootstrap/cache || true

echo ""
echo "==> Terminé ✅  Le CRM est à jour."
