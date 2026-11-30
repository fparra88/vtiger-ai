<?php
/*+***********************************************************************************
 * Throwaway one-off script: creates the Bind config/sync tables, adds the
 * read-only "Facturación Bind" fields to Invoice, and registers the status-
 * verification cron task. Idempotent - safe to run multiple times. Mirrors
 * setup_ai_scoring_fields.php / setup_whatsapp_cron_jobs.php. Delete once
 * packaged as a real vtlib module manifest for deployment.
 *
 * All configuration starts disabled: nothing calls the Bind API until an admin
 * sets credentials in Settings > Bind, and the cron task also starts disabled
 * in Settings > CRON Tasks.
 *************************************************************************************/

require_once 'vendor/autoload.php';
require_once 'config.php';
require_once 'include/database/PearDatabase.php';
require_once 'vtlib/Vtiger/Utils.php';
require_once 'vtlib/Vtiger/Module.php';
require_once 'vtlib/Vtiger/Block.php';
require_once 'vtlib/Vtiger/Field.php';
require_once 'vtlib/Vtiger/Cron.php';
require_once 'modules/Bind/BindSetup.php';

Bind_Setup::install();
echo "Bind setup complete.\n";
echo "Next steps: configure API credentials in Settings > Bind, then enable 'Bind Invoice Status Verification' in Settings > CRON Tasks.\n";
