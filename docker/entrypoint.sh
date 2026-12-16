#!/bin/sh
set -eu

php /usr/local/lib/hoa-configure-smtp.php
exec docker-php-entrypoint "$@"
