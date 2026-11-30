#!/bin/sh
# docs/14 R175 : base dédiée aux restaurations de contrôle, distincte de la base de
# l'application. Exécuté par l'image postgres au PREMIER démarrage seulement (volume vide) ;
# sur un volume existant, créer la base à la main (procédure dans docs/14 §4).
set -e
psql -v ON_ERROR_STOP=1 --username "$POSTGRES_USER" --dbname "$POSTGRES_DB" <<-SQL
    CREATE DATABASE ${BACKUP_VERIFY_DATABASE:-sgdc_restore_check} OWNER "$POSTGRES_USER";
SQL
