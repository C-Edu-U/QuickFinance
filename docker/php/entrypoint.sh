#!/bin/sh
# Local development start-up: bring the database up to date and make sure
# the preset admin from .env exists, then start Apache as the image normally
# does. Neither step can stop the app from starting; problems are printed to
# the container log (docker compose logs app).

cd /var/www || exit 1

php database/migrate.php || echo "Start-up: migrations failed, see above."
php bin/users.php ensure-admin || echo "Start-up: preset admin failed, see above."
php bin/demo.php || echo "Start-up: demo data failed, see above."
# Exchange rates: latest plus history, in the background so Apache starts at once.
(php bin/rates.php sync --days=200 || echo "Start-up: rate sync failed, see above.") &

exec docker-php-entrypoint "$@"
