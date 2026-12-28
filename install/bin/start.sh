#!/bin/bash
# Bring the tables up to date, then serve
set -e
php /opt/smoke/bin/migrate.php
exec apachectl -D FOREGROUND
