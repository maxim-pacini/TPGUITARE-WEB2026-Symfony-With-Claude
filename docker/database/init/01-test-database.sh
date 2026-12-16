#!/bin/bash
# Init MariaDB (volume neuf uniquement) : base de test PHPUnit et droits associés.
# Doctrine ajoute le suffixe "_test%env(default::TEST_TOKEN)%" en env test :
# app_test (et app_test1, app_test2... avec paratest). Aucun mot de passe en dur :
# on réutilise les variables de l'image (MARIADB_DATABASE, MARIADB_USER, MARIADB_ROOT_PASSWORD).
set -euo pipefail

db="${MARIADB_DATABASE:?MARIADB_DATABASE requis}"
user="${MARIADB_USER:?MARIADB_USER requis}"
# Motif de GRANT : les "_" du nom sont échappés pour ne pas servir de joker.
pattern="${db//_/\\_}\\_test%"

MYSQL_PWD="${MARIADB_ROOT_PASSWORD}" mariadb --protocol=socket -uroot <<SQL
CREATE DATABASE IF NOT EXISTS \`${db}_test\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON \`${pattern}\`.* TO '${user}'@'%';
FLUSH PRIVILEGES;
SQL
