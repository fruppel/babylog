#!/bin/sh
# Creates the database the test suite uses and gives the application user access to it.
#
# Doctrine appends "_test" to the database name in the test environment (dbname_suffix in
# config/packages/doctrine.yaml), which is what keeps the functional suite from emptying the
# development data. The image only ever creates MARIADB_DATABASE and only grants the application
# user rights on that one, so without this the suite fails on "Access denied" — and it fails at
# database creation, where the reason is easy to misread as a wrong password.
#
# Runs once, when the data volume is initialised. An existing volume never sees it; `make down-v`
# and `make up` is the way to pick it up.
set -eu

mariadb -u root -p"${MARIADB_ROOT_PASSWORD}" <<SQL
CREATE DATABASE IF NOT EXISTS \`${MARIADB_DATABASE}_test\`
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON \`${MARIADB_DATABASE}_test\`.* TO '${MARIADB_USER}'@'%';
FLUSH PRIVILEGES;
SQL
