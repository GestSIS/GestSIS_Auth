#!/bin/sh
/opt/alt/php86/usr/bin/php /home/sishs/auth.gestsis.ch/artisan users:sync-sapeurs
/opt/alt/php86/usr/bin/php /home/sishs/auth.gestsis.ch/artisan users:process-deactivation
/opt/alt/php86/usr/bin/php /home/sishs/auth.gestsis.ch/artisan users:2fa-reminder
/opt/alt/php86/usr/bin/php /home/sishs/auth.gestsis.ch/artisan sessions:prune
