<?php
/*+***********************************************************************************
 * Bind - lightweight non-entity module (same style as WhatsAppNotifier/AIAssistant).
 * Creates the config/sync tables, adds the read-only "Facturación Bind" fields to
 * Invoice, and registers the status-verification cron job. Idempotent - safe to
 * call on every request/setup run.
 *************************************************************************************/

class Bind_Setup {

	const CONFIG_TABLE = 'vtiger_bind_config';
	const SYNC_TABLE = 'vtiger_bind_invoice_sync';

	/**
	 * Function to create the Bind config and invoice-sync tables if they do not
	 * already exist.
	 */
	public static function createTablesIfNeeded() {
		if (!Vtiger_Utils::CheckTable(self::CONFIG_TABLE)) {
			Vtiger_Utils::CreateTable(
				self::CONFIG_TABLE,
				"(id int(11) NOT NULL AUTO_INCREMENT,
					api_key text,
					api_base_url varchar(255) DEFAULT NULL,
					isactive int(1) DEFAULT 0,
					PRIMARY KEY (id))",
				' ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8'
			);
		}

		if (!Vtiger_Utils::CheckTable(self::SYNC_TABLE)) {
			Vtiger_Utils::CreateTable(
				self::SYNC_TABLE,
				"(id int(11) NOT NULL AUTO_INCREMENT,
					invoiceid int(11) NOT NULL,
					idempotency_key varchar(64) DEFAULT NULL,
					bind_invoice_id varchar(100) DEFAULT NULL,
					bind_status varchar(20) DEFAULT 'pending',
					bind_pdf_documentid int(11) DEFAULT NULL,
					bind_xml_documentid int(11) DEFAULT NULL,
					synced_time datetime DEFAULT NULL,
					response_payload text,
					error_message text,
					PRIMARY KEY (id),
					UNIQUE KEY invoiceid (invoiceid))",
				' ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8'
			);
		}
	}

	/**
	 * Function to add the read-only "Facturación Bind" block/fields to the
	 * Invoice module (bind_invoice_id, bind_status, bind_synced_time). Mirrors
	 * the pattern used by setup_ai_scoring_fields.php for Leads/HelpDesk.
	 */
	public static function addFieldsToInvoiceIfNeeded() {
		require_once 'vtlib/Vtiger/Module.php';
		require_once 'vtlib/Vtiger/Block.php';
		require_once 'vtlib/Vtiger/Field.php';

		$moduleInstance = Vtiger_Module::getInstance('Invoice');
		if (!$moduleInstance) {
			echo "SKIP: Invoice module not found\n";
			return;
		}

		$targetBlock = Vtiger_Block::getInstance('LBL_BIND_BLOCK', $moduleInstance);
		if (!$targetBlock) {
			$targetBlock = new Vtiger_Block();
			$targetBlock->label = 'LBL_BIND_BLOCK';
			$moduleInstance->addBlock($targetBlock);
			echo "Added 'Facturación Bind' block to Invoice\n";
		}

		// $field->table/$field->column are set explicitly (rather than relying on
		// vtlib's default custom-field table) so that Bind_InvoiceSync_Model can
		// update them with a plain SQL UPDATE on vtiger_invoicecf - same reason
		// cron/modules/AIAssistant/aiassistant.service writes ai_score directly to
		// vtiger_leaddetails instead of going through Vtiger_Record_Model::save():
		// it avoids re-triggering Invoice's save handlers/workflows as a side effect
		// of merely recording Bind's sync status.
		if (!Vtiger_Field::getInstance('bind_invoice_id', $moduleInstance)) {
			$field = new Vtiger_Field();
			$field->name = 'bind_invoice_id';
			$field->label = 'Bind Invoice Id';
			$field->table = 'vtiger_invoicecf';
			$field->column = 'bind_invoice_id';
			$field->uitype = 19;
			$field->typeofdata = 'V~O';
			$field->columntype = 'VARCHAR(100)';
			$field->displaytype = 2;
			$targetBlock->addField($field);
			echo "Added bind_invoice_id to Invoice\n";
		}

		if (!Vtiger_Field::getInstance('bind_status', $moduleInstance)) {
			$field = new Vtiger_Field();
			$field->name = 'bind_status';
			$field->label = 'Bind Status';
			$field->table = 'vtiger_invoicecf';
			$field->column = 'bind_status';
			$field->uitype = 19;
			$field->typeofdata = 'V~O';
			$field->columntype = 'VARCHAR(20)';
			$field->displaytype = 2;
			$targetBlock->addField($field);
			echo "Added bind_status to Invoice\n";
		}

		if (!Vtiger_Field::getInstance('bind_synced_time', $moduleInstance)) {
			$field = new Vtiger_Field();
			$field->name = 'bind_synced_time';
			$field->label = 'Bind Synced Time';
			$field->table = 'vtiger_invoicecf';
			$field->column = 'bind_synced_time';
			$field->uitype = 70;
			$field->typeofdata = 'T~O';
			$field->columntype = 'DATETIME';
			$field->displaytype = 2;
			$targetBlock->addField($field);
			echo "Added bind_synced_time to Invoice\n";
		}
	}

	/**
	 * Function to register the Bind invoice status-verification cron job, if not
	 * already registered. Idempotent. Starts disabled until an admin sets the
	 * API credentials in Settings > Bind and enables the task in Settings > CRON
	 * Tasks.
	 */
	public static function registerCronTaskIfNeeded() {
		require_once 'vtlib/Vtiger/Cron.php';

		$adb = PearDatabase::getInstance();
		$name = 'Bind Invoice Status Verification';
		$result = $adb->pquery('SELECT 1 FROM vtiger_cron_task WHERE name = ?', array($name));
		$alreadyRegistered = $result && $adb->num_rows($result) > 0;

		if (!$alreadyRegistered) {
			Vtiger_Cron::register(
				$name,
				'cron/modules/Bind/bind_status_sync.service',
				900,
				'Bind',
				Vtiger_Cron::$STATUS_DISABLED,
				0,
				'Resolves Invoice records left in pending/needs_verification status after "Enviar a Bind" (e.g. the browser closed or the network dropped mid-request), by querying the invoice status/UUID in Bind. Never re-creates an invoice that already has a bind_invoice_id. Configure credentials in Settings > Bind.'
			);
		}
	}

	/**
	 * Registers "Bind" under Settings > Integration so the admin screen
	 * (Settings_Bind_Edit_View) is reachable from the menu. Idempotent.
	 */
	public static function registerSettingsLinkIfNeeded() {
		$adb = PearDatabase::getInstance();
		$name = 'LBL_BIND';
		$exists = $adb->pquery('SELECT 1 FROM vtiger_settings_field WHERE name = ?', array($name));
		if ($exists && $adb->num_rows($exists) > 0) {
			return;
		}

		$blockResult = $adb->pquery('SELECT blockid FROM vtiger_settings_blocks WHERE label = ?', array('LBL_INTEGRATION'));
		if (!$blockResult || $adb->num_rows($blockResult) == 0) {
			echo "SKIP: Settings block LBL_INTEGRATION not found
";
			return;
		}
		$blockId = $adb->query_result($blockResult, 0, 'blockid');

		$seqResult = $adb->pquery('SELECT MAX(sequence) AS max_seq FROM vtiger_settings_field WHERE blockid = ?', array($blockId));
		$sequence = (int) $adb->query_result($seqResult, 0, 'max_seq') + 1;

		$adb->pquery(
			'INSERT INTO vtiger_settings_field(fieldid, blockid, name, iconpath, description, linkto, sequence, active, pinned) VALUES(?,?,?,?,?,?,?,?,?)',
			array($adb->getUniqueID('vtiger_settings_field'), $blockId, $name, '', 'LBL_BIND_DESCRIPTION', 'index.php?module=Bind&parent=Settings&view=Edit', $sequence, 0, 0)
		);
		echo "Registered Bind in Settings > Integration
";
	}

	/**
	 * Convenience wrapper - runs every idempotent setup step in order.
	 */
	public static function install() {
		self::createTablesIfNeeded();
		self::addFieldsToInvoiceIfNeeded();
		self::registerCronTaskIfNeeded();
		self::registerSettingsLinkIfNeeded();
	}
}
