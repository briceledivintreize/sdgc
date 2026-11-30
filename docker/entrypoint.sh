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

# docs/14 R182 : en production, une configuration dangereuse empêche le démarrage.
if [ "${APP_ENV:-production}" = "production" ]; then
    php artisan sgdc:preflight
fi

exec "$@"
