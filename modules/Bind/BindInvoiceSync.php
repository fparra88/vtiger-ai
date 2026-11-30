<?php
/*+***********************************************************************************
 * Bind - shared invoice-sync logic used by both actions/SendInvoice.php,
 * actions/VerifyInvoiceStatus.php and cron/modules/Bind/bind_status_sync.service,
 * so all three entry points apply the exact same idempotency/verification rules.
 *************************************************************************************/

require_once 'modules/Bind/BindSetup.php';
require_once 'modules/Bind/providers/BindAPIProvider.php';

class Bind_InvoiceSync_Model {

	/**
	 * Function to fetch the current vtiger_bind_invoice_sync row for an invoice,
	 * if any.
	 * @param Integer $invoiceId
	 * @return Array|false
	 */
	public static function getSyncRow($invoiceId) {
		Bind_Setup::createTablesIfNeeded();
		$adb = PearDatabase::getInstance();
		$result = $adb->pquery('SELECT * FROM ' . Bind_Setup::SYNC_TABLE . ' WHERE invoiceid = ?', array($invoiceId));
		if ($result && $adb->num_rows($result)) {
			return $adb->query_result_rowdata($result, 0);
		}
		return false;
	}

	/**
	 * Function to attempt sending an Invoice to Bind, following the idempotency
	 * rules agreed in the plan:
	 *  - a row already 'confirmed' is never resent;
	 *  - a brand new attempt gets its own idempotency key, persisted *before* the
	 *    HTTP call, so a lost/ambiguous response still leaves a traceable record;
	 *  - a clear error frees the invoice to be retried with a new key;
	 *  - an ambiguous response is parked as 'needs_verification' and must be
	 *    resolved via verifyStatus(), never by blindly resending.
	 * @param Integer $invoiceId
	 * @return Array ['status' => 'confirmed'|'error'|'needs_verification'|'already_confirmed', 'message' => String]
	 */
	public static function sendInvoice($invoiceId) {
		Bind_Setup::createTablesIfNeeded();

		$existing = self::getSyncRow($invoiceId);
		if ($existing && $existing['bind_status'] === 'confirmed') {
			return array('status' => 'already_confirmed', 'message' => 'Esta factura ya fue enviada a Bind (ID ' . $existing['bind_invoice_id'] . ').');
		}
		if ($existing && $existing['bind_status'] === 'needs_verification') {
			return array('status' => 'needs_verification', 'message' => 'Hay un envío anterior sin confirmar. Verifica el estatus antes de reenviar.');
		}

		$idempotencyKey = 'inv' . $invoiceId . '-' . bin2hex(random_bytes(8));
		self::upsertSyncRow($invoiceId, array('idempotency_key' => $idempotencyKey, 'bind_status' => 'pending'));

		try {
			$provider = Bind_BindAPIProvider_Model::getInstance();
		} catch (Exception $e) {
			self::upsertSyncRow($invoiceId, array('bind_status' => 'error', 'error_message' => $e->getMessage()));
			return array('status' => 'error', 'message' => $e->getMessage());
		}

		$result = $provider->createInvoice(self::buildInvoicePayload($invoiceId), $idempotencyKey);
		return self::applyProviderResult($invoiceId, $idempotencyKey, $result);
	}

	/**
	 * Function to resolve a 'pending'/'needs_verification' row by consulting
	 * Bind for the real outcome of a previous attempt. Used by the manual
	 * "Verificar estatus" action and by the bind_status_sync.service cron.
	 * @param Integer $invoiceId
	 * @return Array Same shape as sendInvoice()
	 */
	public static function verifyStatus($invoiceId) {
		$existing = self::getSyncRow($invoiceId);
		if (!$existing) {
			return array('status' => 'error', 'message' => 'No hay ningún envío a Bind registrado para esta factura.');
		}
		if ($existing['bind_status'] === 'confirmed') {
			return array('status' => 'already_confirmed', 'message' => 'Esta factura ya está confirmada en Bind (ID ' . $existing['bind_invoice_id'] . ').');
		}

		try {
			$provider = Bind_BindAPIProvider_Model::getInstance();
		} catch (Exception $e) {
			return array('status' => 'error', 'message' => $e->getMessage());
		}

		$result = $provider->getInvoiceStatusByIdempotencyKey($existing['idempotency_key']);

		if ($result['outcome'] === 'not_found') {
			// Bind confirms this attempt never created an invoice - free it up for a fresh attempt.
			self::upsertSyncRow($invoiceId, array('bind_status' => 'error', 'error_message' => 'Bind confirmó que la factura nunca se creó; se puede reintentar.'));
			return array('status' => 'error', 'message' => 'Bind confirmó que esta factura nunca llegó a crearse. Puedes reintentar "Enviar a Bind".');
		}

		return self::applyProviderResult($invoiceId, $existing['idempotency_key'], $result);
	}

	/**
	 * Function to translate a Bind_BindAPIProvider_Model outcome into a sync-row
	 * update plus (on success) the Documents attachment, shared by sendInvoice()
	 * and verifyStatus().
	 */
	private static function applyProviderResult($invoiceId, $idempotencyKey, array $result) {
		switch ($result['outcome']) {
			case 'confirmed':
				$pdfDocId = null;
				$xmlDocId = null;
				if (!empty($result['pdf_base64'])) {
					$pdfDocId = self::attachDocument($invoiceId, 'Factura_Bind_' . $result['bind_invoice_id'] . '.pdf', 'application/pdf', base64_decode($result['pdf_base64']));
				}
				if (!empty($result['xml_base64'])) {
					$xmlDocId = self::attachDocument($invoiceId, 'Factura_Bind_' . $result['bind_invoice_id'] . '.xml', 'application/xml', base64_decode($result['xml_base64']));
				}

				$syncedTime = date('Y-m-d H:i:s');
				self::upsertSyncRow($invoiceId, array(
					'idempotency_key' => $idempotencyKey,
					'bind_invoice_id' => $result['bind_invoice_id'],
					'bind_status' => 'confirmed',
					'bind_pdf_documentid' => $pdfDocId,
					'bind_xml_documentid' => $xmlDocId,
					'synced_time' => $syncedTime,
					'response_payload' => $result['raw'],
					'error_message' => null,
				));
				self::updateInvoiceCustomFields($invoiceId, $result['bind_invoice_id'], 'confirmed', $syncedTime);

				return array('status' => 'confirmed', 'message' => 'Factura creada en Bind (ID ' . $result['bind_invoice_id'] . ').');

			case 'error':
				self::upsertSyncRow($invoiceId, array('idempotency_key' => $idempotencyKey, 'bind_status' => 'error', 'error_message' => $result['error'], 'response_payload' => $result['raw']));
				self::updateInvoiceCustomFields($invoiceId, null, 'error', null);
				return array('status' => 'error', 'message' => $result['error']);

			case 'ambiguous':
			default:
				self::upsertSyncRow($invoiceId, array('idempotency_key' => $idempotencyKey, 'bind_status' => 'needs_verification', 'error_message' => $result['error'], 'response_payload' => $result['raw']));
				self::updateInvoiceCustomFields($invoiceId, null, 'needs_verification', null);
				return array('status' => 'needs_verification', 'message' => 'La respuesta de Bind fue ambigua (' . $result['error'] . '). Verifica el estatus antes de reintentar.');
		}
	}

	/**
	 * Function to build the payload sent to Bind from the vtiger Invoice record.
	 * TODO: confirm with Bind's real API reference the exact JSON field names
	 * expected (cliente/RFC, conceptos, impuestos, forma de pago, etc.) - this
	 * passes through the raw invoice + line item data so the mapping can be
	 * adjusted in one place once that reference is available.
	 */
	private static function buildInvoicePayload($invoiceId) {
		$adb = PearDatabase::getInstance();

		$invoiceResult = $adb->pquery(
			'SELECT vtiger_invoice.*, vtiger_crmentity.label AS invoice_label, vtiger_account.accountname
				FROM vtiger_invoice
				INNER JOIN vtiger_crmentity ON vtiger_crmentity.crmid = vtiger_invoice.invoiceid
				LEFT JOIN vtiger_account ON vtiger_account.accountid = vtiger_invoice.accountid
				WHERE vtiger_invoice.invoiceid = ? AND vtiger_crmentity.deleted = 0',
			array($invoiceId)
		);
		if (!$invoiceResult || !$adb->num_rows($invoiceResult)) {
			throw new Exception('Invoice ' . $invoiceId . ' not found');
		}
		$invoiceRow = $adb->query_result_rowdata($invoiceResult, 0);

		$lineItemsResult = $adb->pquery(
			'SELECT vtiger_inventoryproductrel.*, vtiger_products.productname
				FROM vtiger_inventoryproductrel
				LEFT JOIN vtiger_products ON vtiger_products.productid = vtiger_inventoryproductrel.productid
				WHERE vtiger_inventoryproductrel.id = ?',
			array($invoiceId)
		);
		$lineItems = array();
		if ($lineItemsResult) {
			for ($i = 0, $numRows = $adb->num_rows($lineItemsResult); $i < $numRows; $i++) {
				$lineItems[] = $adb->query_result_rowdata($lineItemsResult, $i);
			}
		}

		return array('invoice' => $invoiceRow, 'line_items' => $lineItems);
	}

	/**
	 * Function to create a Documents record from raw bytes (downloaded from
	 * Bind) and attach it to the Invoice via vtiger_senotesrel - the same
	 * related-list mechanism modules/Documents/Documents.php itself uses.
	 * @return Integer the new Documents crmid
	 */
	private static function attachDocument($invoiceId, $fileName, $mimeType, $binaryContent) {
		$tmpPath = tempnam(sys_get_temp_dir(), 'bind');
		file_put_contents($tmpPath, $binaryContent);

		$documentsEntity = CRMEntity::getInstance('Documents');
		$fileFieldName = $documentsEntity->getFile_FieldName();
		$fileTypeFieldName = $documentsEntity->getFileTypeFieldName();

		// Fake a $_FILES entry pointing at our temp file - Documents::save_module()
		// moves it into storage/ via copy($_FILES[...]['tmp_name'], ...), which
		// works on any readable file, not only a real HTTP upload.
		$_FILES[$fileFieldName] = array(
			'name' => $fileName,
			'type' => $mimeType,
			'tmp_name' => $tmpPath,
			'error' => 0,
			'size' => strlen($binaryContent),
		);

		$documentsEntity->column_fields['notes_title'] = $fileName;
		$documentsEntity->column_fields[$fileTypeFieldName] = 'I';
		$documentsEntity->column_fields['folderid'] = 1;
		$documentsEntity->column_fields['notecontent'] = 'Documento generado por Bind al timbrar esta factura.';
		$documentsEntity->column_fields['document_source'] = 0;
		$documentsEntity->column_fields['assigned_user_id'] = Users_Record_Model::getCurrentUserModel()->getId();
		$documentsEntity->mode = '';
		$documentsEntity->parentid = $invoiceId;

		$documentsEntity->save('Documents');

		@unlink($tmpPath);
		unset($_FILES[$fileFieldName]);

		return $documentsEntity->id;
	}

	/**
	 * Function to update the read-only bind_* custom fields on the Invoice
	 * record with a plain SQL UPDATE (see the comment in BindSetup.php on why -
	 * avoids re-triggering Invoice's save handlers/workflows).
	 */
	private static function updateInvoiceCustomFields($invoiceId, $bindInvoiceId, $status, $syncedTime) {
		$adb = PearDatabase::getInstance();
		$adb->pquery(
			'UPDATE vtiger_invoicecf SET bind_invoice_id = ?, bind_status = ?, bind_synced_time = ? WHERE invoiceid = ?',
			array($bindInvoiceId, $status, $syncedTime, $invoiceId)
		);
	}

	/**
	 * Function to insert or update the vtiger_bind_invoice_sync row for an
	 * invoice (one row per invoice, enforced by its UNIQUE KEY on invoiceid).
	 */
	private static function upsertSyncRow($invoiceId, array $fields) {
		$adb = PearDatabase::getInstance();
		$existing = $adb->pquery('SELECT 1 FROM ' . Bind_Setup::SYNC_TABLE . ' WHERE invoiceid = ?', array($invoiceId));

		if ($existing && $adb->num_rows($existing)) {
			$setClauses = array();
			$params = array();
			foreach ($fields as $column => $value) {
				$setClauses[] = $column . ' = ?';
				$params[] = $value;
			}
			$params[] = $invoiceId;
			$adb->pquery('UPDATE ' . Bind_Setup::SYNC_TABLE . ' SET ' . implode(', ', $setClauses) . ' WHERE invoiceid = ?', $params);
		} else {
			$fields['invoiceid'] = $invoiceId;
			$columns = array_keys($fields);
			$placeholders = array_fill(0, count($columns), '?');
			$adb->pquery(
				'INSERT INTO ' . Bind_Setup::SYNC_TABLE . ' (' . implode(', ', $columns) . ') VALUES (' . implode(', ', $placeholders) . ')',
				array_values($fields)
			);
		}
	}

	/**
	 * Function used by the cron job to find rows stuck in 'pending'/'needs_verification'.
	 * @param Integer $olderThanMinutes Only rows last touched more than this long ago
	 * @return Array List of invoiceid
	 */
	public static function getInvoiceIdsPendingVerification($olderThanMinutes = 10) {
		Bind_Setup::createTablesIfNeeded();
		$adb = PearDatabase::getInstance();
		$result = $adb->pquery(
			"SELECT invoiceid FROM " . Bind_Setup::SYNC_TABLE . "
				WHERE bind_status IN ('pending', 'needs_verification')
				AND (synced_time IS NULL OR synced_time < DATE_SUB(NOW(), INTERVAL ? MINUTE))",
			array($olderThanMinutes)
		);
		$invoiceIds = array();
		if ($result) {
			for ($i = 0, $numRows = $adb->num_rows($result); $i < $numRows; $i++) {
				$invoiceIds[] = $adb->query_result($result, $i, 'invoiceid');
			}
		}
		return $invoiceIds;
	}
}
