#!/bin/sh
set -e

echo "[entrypoint] waiting for database..."
until php -r "try { new PDO('pgsql:host=db;port=5432;dbname=growth', 'growth', 'growth'); exit(0); } catch (Throwable \$e) { exit(1); }" 2>/dev/null; do
    sleep 1
done
echo "[entrypoint] database is up"

echo "[entrypoint] running app:db:init (idempotent schema + seed)..."
php bin/console app:db:init --no-interaction

echo "[entrypoint] starting server: $*"
exec "$@"
