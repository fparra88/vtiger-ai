<?php
/*+***********************************************************************************
 * WhatsAppTemplates - lightweight non-entity module (Tools menu) to manage the
 * Meta WhatsApp message templates of the configured WhatsApp Business Account.
 * Templates are cached locally in vtiger_whatsapp_templates.
 *************************************************************************************/

require_once 'modules/WhatsAppNotifier/WhatsAppNotifierSetup.php';

class WhatsAppTemplates {

	/**
	 * Creates the local cache table. Idempotent.
	 */
	public static function createTablesIfNeeded() {
		if (!Vtiger_Utils::CheckTable('vtiger_whatsapp_templates')) {
			Vtiger_Utils::CreateTable(
				'vtiger_whatsapp_templates',
				"(id int(11) NOT NULL AUTO_INCREMENT,
					meta_id varchar(50) DEFAULT NULL,
					name varchar(512) NOT NULL,
					language varchar(20) NOT NULL,
					category varchar(30) DEFAULT NULL,
					status varchar(30) DEFAULT NULL,
					rejected_reason varchar(255) DEFAULT NULL,
					components mediumtext,
					synced_time datetime DEFAULT NULL,
					PRIMARY KEY (id),
					UNIQUE KEY name_language (name(190), language))",
				' ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8'
			);
		}
		WhatsAppNotifier_Setup::createTablesIfNeeded();
	}

	/**
	 * Registers the module (tab) under the Tools app and the Tools parent menu.
	 * Idempotent.
	 */
	public static function install() {
		self::createTablesIfNeeded();

		$moduleName = 'WhatsAppTemplates';
		$module = Vtiger_Module::getInstance($moduleName);
		if (!$module) {
			$module = new Vtiger_Module();
			$module->name = $moduleName;
			$module->label = $moduleName;
			$module->parent = 'Tools';
			$module->isentitytype = false;
			$module->save();
		}

		// Show it under the Tools app (same table Settings_MenuEditor_Module_Model::addModuleToApp writes).
		$adb = PearDatabase::getInstance();
		$result = $adb->pquery('SELECT 1 FROM vtiger_app2tab WHERE appname = ? AND tabid = ?', array('TOOLS', $module->id));
		if (!$adb->num_rows($result)) {
			$seqResult = $adb->pquery('SELECT MAX(sequence) AS seq FROM vtiger_app2tab WHERE appname = ?', array('TOOLS'));
			$sequence = (int) $adb->query_result($seqResult, 0, 'seq') + 1;
			$adb->pquery('INSERT INTO vtiger_app2tab(tabid, appname, sequence) VALUES (?, ?, ?)', array($module->id, 'TOOLS', $sequence));
		}

		$menu = Vtiger_Menu::getInstance('Tools');
		if ($menu) {
			$menu->addModule($module);
		}

		create_tab_data_file();
		create_parenttab_data_file();
		return $module;
	}
}
