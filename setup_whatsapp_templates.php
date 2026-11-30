<?php
/*+***********************************************************************************
 * One-shot, idempotent installer for the "Plantillas Whatsapp" module (Tools menu):
 * creates the local template cache table, adds the app_id column to the WhatsApp
 * provider config, registers the module tab under Tools and regenerates tabdata.
 * Run once per environment:  php setup_whatsapp_templates.php
 *************************************************************************************/

chdir(dirname(__FILE__));
require_once 'vendor/autoload.php';
require_once 'config.php';
require_once 'include/database/PearDatabase.php';
require_once 'vtlib/Vtiger/Utils.php';
require_once 'vtlib/Vtiger/Module.php';
require_once 'vtlib/Vtiger/Menu.php';
require_once 'include/utils/utils.php';
require_once 'modules/WhatsAppTemplates/WhatsAppTemplates.php';

$module = WhatsAppTemplates::install();
echo "Plantillas Whatsapp module registered (tabid {$module->id}).\n";
echo "Next: clear test/templates_c, set the App Id in Settings > WhatsApp provider (needed only for media headers), then open Tools > Plantillas Whatsapp and press 'Sync with Meta'.\n";
