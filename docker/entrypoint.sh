#!/bin/sh
# Prépare les caches Laravel au démarrage (la configuration dépend des variables
# d'environnement, donc pas au build). Les migrations ne sont JAMAIS lancées
# automatiquement : elles se font par une commande explicite (cahier §0.1 r.4).
set -e

if [ "${SKIP_LARAVEL_CACHE:-0}" != "1" ]; then
    php artisan config:cache
    php artisan route:cache
    php artisan view:cache
    php artisan event:cache
fi

exec "$@"
