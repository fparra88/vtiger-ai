<?php
/*+***********************************************************************************
 * Bind - facturación electrónica provider.
 *
 * Thin cURL client over Bind's REST API (API key auth, cURL nativo, sin SDK -
 * mismo estilo que modules/WhatsAppNotifier/providers/MetaCloudAPIProvider.php).
 *
 * IMPORTANT: the exact endpoint paths, auth header name, and payload/response
 * field names below are best-effort placeholders following Bind's documented
 * recommendation (idempotencia, manejo de errores/reintentos, verificación
 * posterior por folio/UUID). Confirm and adjust them against the real Bind API
 * reference before enabling this in production - search for "TODO: confirm with
 * Bind docs" below.
 *************************************************************************************/

require_once 'modules/Bind/BindSetup.php';
include_once 'include/Zend/Json.php';

class Bind_BindAPIProvider_Model {

	const DEFAULT_API_BASE_URL = 'https://api.bind.com.mx';

	private $apiKey;
	private $apiBaseUrl;

	/**
	 * Function to get an instance of the provider, initialised with the currently
	 * active configuration row.
	 * @return Bind_BindAPIProvider_Model
	 * @throws Exception if no active configuration exists
	 */
	public static function getInstance() {
		Bind_Setup::createTablesIfNeeded();

		$adb = PearDatabase::getInstance();
		$result = $adb->pquery('SELECT * FROM vtiger_bind_config WHERE isactive = 1 LIMIT 1', array());

		if (!$result || !$adb->num_rows($result)) {
			throw new Exception('Bind provider not configured. Configure it in Settings > Bind.');
		}

		$row = $adb->query_result_rowdata($result, 0);

		$instance = new self();
		$instance->apiKey = Vtiger_Functions::fromProtectedText($row['api_key']);
		$instance->apiBaseUrl = !empty($row['api_base_url']) ? rtrim($row['api_base_url'], '/') : self::DEFAULT_API_BASE_URL;

		return $instance;
	}

	/**
	 * Function to create (and timbrar) an invoice in Bind.
	 * @param Array $invoiceData Payload built from the vtiger Invoice record (client, conceptos, montos, ...)
	 * @param String $idempotencyKey Our own idempotency key, generated and persisted *before* this call
	 *   (see Bind_InvoiceSync_Model::sendInvoice()). Passed both as a header and as a payload field so a
	 *   retried request with the same key is recognised as a duplicate by Bind, if it supports that.
	 *   TODO: confirm with Bind docs whether it has a native idempotency-key / external-reference field;
	 *   if not, this key still protects us locally against vtiger-side duplicate sends.
	 * @return Array ['outcome' => 'confirmed'|'error'|'ambiguous', 'bind_invoice_id' => ?, 'status' => ?,
	 *   'pdf_base64' => ?, 'xml_base64' => ?, 'error' => ?, 'raw' => string]
	 */
	public function createInvoice(array $invoiceData, $idempotencyKey) {
		// TODO: confirm with Bind docs - endpoint path, and whether the UUID fiscal
		// comes back directly here or only after timbrado completes asynchronously.
		$url = $this->apiBaseUrl . '/v1/invoices';

		$payload = $invoiceData;
		$payload['idempotency_key'] = $idempotencyKey;
		$payload['external_reference'] = $idempotencyKey;

		return $this->dispatch('POST', $url, $payload, $idempotencyKey);
	}

	/**
	 * Function to consult the current status/UUID fiscal of a previously attempted
	 * invoice, keyed by our idempotency key (used when the create call's response
	 * was ambiguous - timeout/5xx - to find out whether it actually got created in
	 * Bind before allowing any new attempt).
	 * TODO: confirm with Bind docs - the real "consultar comprobante" endpoint,
	 * and whether it can be queried by our external_reference/idempotency_key or
	 * only by Bind's own invoice id/folio/UUID.
	 * @param String $idempotencyKey
	 * @return Array Same shape as createInvoice(), plus 'outcome' => 'not_found' when Bind confirms it was never created.
	 */
	public function getInvoiceStatusByIdempotencyKey($idempotencyKey) {
		$url = $this->apiBaseUrl . '/v1/invoices?external_reference=' . rawurlencode($idempotencyKey);

		return $this->dispatch('GET', $url, null, $idempotencyKey);
	}

	/**
	 * Function to POST/GET the request to the Bind API and classify the response
	 * into a clear outcome: 'confirmed' (Bind fiscal UUID present), 'error' (clear
	 * validation/auth failure - safe to let the caller retry with a new key),
	 * or 'ambiguous' (timeout/5xx/unreadable response - caller must verify status
	 * before retrying, never blindly resend).
	 */
	private function dispatch($httpMethod, $url, $payload, $idempotencyKey) {
		$jsonPayload = $payload !== null ? Zend_Json::encode($payload) : null;

		$curlHandle = curl_init($url);
		curl_setopt($curlHandle, CURLOPT_CUSTOMREQUEST, $httpMethod);
		if ($jsonPayload !== null) {
			curl_setopt($curlHandle, CURLOPT_POSTFIELDS, $jsonPayload);
		}
		curl_setopt($curlHandle, CURLOPT_HTTPHEADER, array(
			// TODO: confirm with Bind docs - exact header name for the API key
			// (seen conventions: 'Authorization: Bearer <key>' or 'X-Api-Key: <key>').
			'Authorization: Bearer ' . $this->apiKey,
			'Content-Type: application/json',
			'Idempotency-Key: ' . $idempotencyKey,
		));
		curl_setopt($curlHandle, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($curlHandle, CURLOPT_SSL_VERIFYPEER, true);
		curl_setopt($curlHandle, CURLOPT_CONNECTTIMEOUT, 10);
		curl_setopt($curlHandle, CURLOPT_TIMEOUT, 30);

		$responseBody = curl_exec($curlHandle);
		$curlErrno = curl_errno($curlHandle);
		$curlError = curl_error($curlHandle);
		$httpStatus = curl_getinfo($curlHandle, CURLINFO_HTTP_CODE);
		curl_close($curlHandle);

		// Network-level failure (timeout, DNS, connection reset mid-request) - we
		// genuinely do not know whether Bind received/processed the request.
		if ($curlErrno !== 0 || $responseBody === false) {
			return array('outcome' => 'ambiguous', 'error' => 'cURL error (' . $curlErrno . '): ' . $curlError, 'raw' => '');
		}

		$responseData = Zend_Json::decode($responseBody, Zend_Json::TYPE_ARRAY);

		// 5xx: Bind's own infrastructure failed - also ambiguous, do not assume
		// the invoice was not created (it may have been timbrada before the error).
		if ($httpStatus >= 500) {
			return array('outcome' => 'ambiguous', 'error' => 'Bind server error (HTTP ' . $httpStatus . ')', 'raw' => (string) $responseBody);
		}

		// 404 on the status-check endpoint - Bind confirms the invoice was never created.
		if ($httpMethod === 'GET' && $httpStatus === 404) {
			return array('outcome' => 'not_found', 'raw' => (string) $responseBody);
		}

		// Clear 4xx - validation/auth error, nothing was created in Bind, safe to retry with a new key.
		if ($httpStatus >= 400) {
			$errorMessage = (is_array($responseData) && isset($responseData['message']))
				? $responseData['message']
				: ('HTTP ' . $httpStatus . ' from Bind: ' . substr((string) $responseBody, 0, 500));
			return array('outcome' => 'error', 'error' => $errorMessage, 'raw' => (string) $responseBody);
		}

		// TODO: confirm with Bind docs - the actual field names for the fiscal
		// UUID/folio and for the base64-encoded PDF/XML (or download URLs).
		if (is_array($responseData) && !empty($responseData['uuid'])) {
			return array(
				'outcome' => 'confirmed',
				'bind_invoice_id' => isset($responseData['id']) ? $responseData['id'] : $responseData['uuid'],
				'status' => isset($responseData['status']) ? $responseData['status'] : 'confirmed',
				'pdf_base64' => isset($responseData['pdf_base64']) ? $responseData['pdf_base64'] : null,
				'xml_base64' => isset($responseData['xml_base64']) ? $responseData['xml_base64'] : null,
				'raw' => (string) $responseBody,
			);
		}

		// 2xx but no fiscal UUID yet (e.g. Bind accepted the request and is
		// timbrando asynchronously) - ambiguous, needs a later status check.
		return array('outcome' => 'ambiguous', 'error' => 'Bind accepted the request but has not confirmed timbrado yet', 'raw' => (string) $responseBody);
	}
}
