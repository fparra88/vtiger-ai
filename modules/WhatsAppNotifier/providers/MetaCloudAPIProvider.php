<?php
/*+***********************************************************************************
 * WhatsAppNotifier - Meta WhatsApp Cloud API provider.
 *
 * Lightweight, single-provider send client. Loads the active config row from
 * vtiger_whatsappnotifier_servers (decrypting the access token), sends either a
 * pre-approved template message (for business-initiated / proactive sends) or a
 * free-form text message (only valid inside an active 24h customer session), and
 * logs every attempt to vtiger_whatsappnotifier_log.
 *************************************************************************************/

require_once 'modules/WhatsAppNotifier/WhatsAppNotifierSetup.php';
include_once 'include/Zend/Json.php';

class WhatsAppNotifier_MetaCloudAPIProvider_Model {

	const API_VERSION = 'v19.0';
	const API_BASE_URL = 'https://graph.facebook.com';

	private $phoneNumberId;
	private $accessToken;
	private $businessAccountId;
	private $verifyToken;
	private $appId;

	/**
	 * Function to get an instance of the provider, initialised with the currently
	 * active configuration row.
	 * @return WhatsAppNotifier_MetaCloudAPIProvider_Model
	 * @throws Exception if no active configuration exists
	 */
	public static function getInstance() {
		WhatsAppNotifier_Setup::createTablesIfNeeded();

		$adb = PearDatabase::getInstance();
		$result = $adb->pquery('SELECT * FROM vtiger_whatsappnotifier_servers WHERE isactive = 1 LIMIT 1', array());

		if (!$result || !$adb->num_rows($result)) {
			throw new Exception('WhatsApp provider not configured');
		}

		$row = $adb->query_result_rowdata($result, 0);

		$instance = new self();
		$instance->phoneNumberId = $row['phone_number_id'];
		$instance->accessToken = Vtiger_Functions::fromProtectedText($row['access_token']);
		$instance->businessAccountId = $row['business_account_id'];
		$instance->verifyToken = $row['verify_token'];
		$instance->appId = isset($row['app_id']) ? $row['app_id'] : null;

		return $instance;
	}

	/**
	 * Generic Graph API request (used for the template management endpoints).
	 * @param String $method GET|POST|DELETE
	 * @param String $path Path after the API version, e.g. '123/message_templates'
	 * @param Array $params Query string (GET/DELETE) or JSON body (POST)
	 * @return Array ['success'=>bool, 'data'=>Array|null, 'error'=>?String]
	 */
	private function request($method, $path, array $params = array()) {
		$url = self::API_BASE_URL . '/' . self::API_VERSION . '/' . ltrim($path, '/');
		$curlHandle = curl_init();
		$headers = array('Authorization: Bearer ' . $this->accessToken);

		if ($method === 'POST') {
			curl_setopt($curlHandle, CURLOPT_POST, true);
			curl_setopt($curlHandle, CURLOPT_POSTFIELDS, Zend_Json::encode($params));
			$headers[] = 'Content-Type: application/json';
		} else {
			if (!empty($params)) {
				$url .= (strpos($url, '?') === false ? '?' : '&') . http_build_query($params);
			}
			curl_setopt($curlHandle, CURLOPT_CUSTOMREQUEST, $method);
		}
		curl_setopt($curlHandle, CURLOPT_URL, $url);
		curl_setopt($curlHandle, CURLOPT_HTTPHEADER, $headers);
		curl_setopt($curlHandle, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($curlHandle, CURLOPT_SSL_VERIFYPEER, true);
		curl_setopt($curlHandle, CURLOPT_TIMEOUT, 30);

		$responseBody = curl_exec($curlHandle);
		$curlError = curl_error($curlHandle);
		curl_close($curlHandle);

		return $this->parseResponse($responseBody, $curlError);
	}

	private function parseResponse($responseBody, $curlError) {
		if ($responseBody === false) {
			return array('success' => false, 'data' => null, 'error' => 'cURL error: ' . $curlError);
		}
		$data = json_decode($responseBody, true);
		if (!is_array($data)) {
			return array('success' => false, 'data' => null, 'error' => 'Unexpected response from WhatsApp API: ' . $responseBody);
		}
		if (isset($data['error'])) {
			$message = isset($data['error']['error_user_msg']) ? $data['error']['error_user_msg'] : (isset($data['error']['message']) ? $data['error']['message'] : 'Unknown error');
			return array('success' => false, 'data' => $data, 'error' => $message);
		}
		return array('success' => true, 'data' => $data, 'error' => null);
	}

	public function getAppId() {
		return $this->appId;
	}

	/**
	 * List every message template of the WhatsApp Business Account (follows paging).
	 * @return Array ['success'=>bool, 'templates'=>Array, 'error'=>?String]
	 */
	public function listTemplates() {
		$templates = array();
		$path = $this->businessAccountId . '/message_templates';
		$params = array('fields' => 'id,name,language,category,status,components,rejected_reason', 'limit' => 100);
		for ($page = 0; $page < 50; $page++) {
			$response = $this->request('GET', $path, $params);
			if (!$response['success']) {
				return array('success' => false, 'templates' => array(), 'error' => $response['error']);
			}
			if (!empty($response['data']['data'])) {
				$templates = array_merge($templates, $response['data']['data']);
			}
			if (empty($response['data']['paging']['cursors']['after']) || empty($response['data']['paging']['next'])) {
				break;
			}
			$params['after'] = $response['data']['paging']['cursors']['after'];
		}
		return array('success' => true, 'templates' => $templates, 'error' => null);
	}

	/**
	 * Create a message template (goes to Meta review, status PENDING).
	 * @param Array $components Meta "components" array (HEADER/BODY/FOOTER/BUTTONS)
	 * @return Array ['success'=>bool, 'data'=>?, 'error'=>?]
	 */
	public function createTemplate($name, $languageCode, $category, array $components) {
		return $this->request('POST', $this->businessAccountId . '/message_templates', array(
			'name' => $name,
			'language' => $languageCode,
			'category' => $category,
			'components' => $components,
		));
	}

	/**
	 * Delete every language version of a template by name.
	 */
	public function deleteTemplate($name) {
		return $this->request('DELETE', $this->businessAccountId . '/message_templates', array('name' => $name));
	}

	/**
	 * Resumable Upload API: uploads a local file and returns the header handle that
	 * Meta requires as the sample ("header_handle") of a media header template.
	 * @return Array ['success'=>bool, 'handle'=>?String, 'error'=>?String]
	 */
	public function uploadSampleMedia($filePath, $mimeType) {
		if (empty($this->appId)) {
			return array('success' => false, 'handle' => null, 'error' => 'App Id is not configured (Settings > WhatsApp Provider Configuration)');
		}
		if (!is_file($filePath)) {
			return array('success' => false, 'handle' => null, 'error' => 'File not found');
		}

		$session = $this->request('POST', $this->appId . '/uploads?' . http_build_query(array(
			'file_length' => filesize($filePath),
			'file_type' => $mimeType,
			'file_name' => basename($filePath),
		)));
		if (!$session['success'] || empty($session['data']['id'])) {
			return array('success' => false, 'handle' => null, 'error' => $session['error'] ?: 'Could not start upload session');
		}

		// The upload endpoint takes the raw bytes and an "OAuth" (not Bearer) header.
		$url = self::API_BASE_URL . '/' . self::API_VERSION . '/' . $session['data']['id'];
		$curlHandle = curl_init($url);
		curl_setopt($curlHandle, CURLOPT_POST, true);
		curl_setopt($curlHandle, CURLOPT_POSTFIELDS, file_get_contents($filePath));
		curl_setopt($curlHandle, CURLOPT_HTTPHEADER, array(
			'Authorization: OAuth ' . $this->accessToken,
			'file_offset: 0',
		));
		curl_setopt($curlHandle, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($curlHandle, CURLOPT_SSL_VERIFYPEER, true);
		curl_setopt($curlHandle, CURLOPT_TIMEOUT, 120);
		$responseBody = curl_exec($curlHandle);
		$curlError = curl_error($curlHandle);
		curl_close($curlHandle);

		$upload = $this->parseResponse($responseBody, $curlError);
		if (!$upload['success'] || empty($upload['data']['h'])) {
			return array('success' => false, 'handle' => null, 'error' => $upload['error'] ?: 'Upload failed');
		}
		return array('success' => true, 'handle' => $upload['data']['h'], 'error' => null);
	}

	/**
	 * Function to send a pre-approved template message (usable outside an active
	 * 24h customer session window).
	 * @param String $toNumber E.164 number without the leading '+' (e.g. 15551234567)
	 * @param String $templateName Name of the pre-approved template in Meta Business Manager
	 * @param Array $bodyParams List of text parameters to fill the template body placeholders
	 * @param String $languageCode Template language code (default en_US)
	 * @return Array ['success'=>bool, 'message_id'=>?, 'error'=>?]
	 */
	public function sendTemplate($toNumber, $templateName, array $bodyParams = array(), $languageCode = 'en_US', $relatedCrmId = null, $relatedModule = null, array $extraComponents = array()) {
		$components = array();
		// Header component (media link / text variable) must come first.
		foreach ($extraComponents as $extra) {
			if (isset($extra['type']) && $extra['type'] === 'header') {
				$components[] = $extra;
			}
		}
		if (!empty($bodyParams)) {
			$parameters = array();
			foreach ($bodyParams as $param) {
				$parameters[] = array('type' => 'text', 'text' => (string) $param);
			}
			$components[] = array('type' => 'body', 'parameters' => $parameters);
		}
		// Button components (url variable, copy code, quick reply payload) go last.
		foreach ($extraComponents as $extra) {
			if (isset($extra['type']) && $extra['type'] === 'button') {
				$components[] = $extra;
			}
		}

		$template = array(
			'name' => $templateName,
			'language' => array('code' => $languageCode),
		);
		if (!empty($components)) {
			$template['components'] = $components;
		}

		$payload = array(
			'messaging_product' => 'whatsapp',
			'to' => $toNumber,
			'type' => 'template',
			'template' => $template,
		);

		$messageBody = 'template:' . $templateName . ' params:' . Zend_Json::encode($bodyParams);

		return $this->dispatch($payload, $toNumber, $templateName, $messageBody, $relatedCrmId, $relatedModule);
	}

	/**
	 * Function to send a free-form text message. Only valid inside an active 24h
	 * customer session (e.g. replying from the live-chat feature) - not usable for
	 * proactive / business-initiated sends.
	 * @param String $toNumber E.164 number without the leading '+'
	 * @param String $body Message text
	 * @return Array ['success'=>bool, 'message_id'=>?, 'error'=>?]
	 */
	public function sendText($toNumber, $body) {
		$payload = array(
			'messaging_product' => 'whatsapp',
			'to' => $toNumber,
			'type' => 'text',
			'text' => array('body' => $body),
		);

		return $this->dispatch($payload, $toNumber, null, $body);
	}

	/**
	 * Function to POST the message payload to the Graph API and log the attempt.
	 * @param Array $payload
	 * @param String $toNumber
	 * @param String|null $templateName
	 * @param String $messageBody Rendered content being sent, for audit logging
	 * @return Array ['success'=>bool, 'message_id'=>?, 'error'=>?]
	 */
	private function dispatch(array $payload, $toNumber, $templateName, $messageBody, $relatedCrmId = null, $relatedModule = null) {
		$url = self::API_BASE_URL . '/' . self::API_VERSION . '/' . $this->phoneNumberId . '/messages';
		$jsonPayload = Zend_Json::encode($payload);

		$success = false;
		$messageId = null;
		$errorMessage = null;

		$curlHandle = curl_init($url);
		curl_setopt($curlHandle, CURLOPT_POST, true);
		curl_setopt($curlHandle, CURLOPT_POSTFIELDS, $jsonPayload);
		curl_setopt($curlHandle, CURLOPT_HTTPHEADER, array(
			'Authorization: Bearer ' . $this->accessToken,
			'Content-Type: application/json',
		));
		curl_setopt($curlHandle, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($curlHandle, CURLOPT_SSL_VERIFYPEER, true);
		curl_setopt($curlHandle, CURLOPT_TIMEOUT, 30);

		$responseBody = curl_exec($curlHandle);
		$curlError = curl_error($curlHandle);
		curl_close($curlHandle);

		if ($responseBody === false) {
			$errorMessage = 'cURL error: ' . $curlError;
		} else {
			$responseData = Zend_Json::decode($responseBody, Zend_Json::TYPE_ARRAY);
			if (is_array($responseData) && isset($responseData['messages'][0]['id'])) {
				$success = true;
				$messageId = $responseData['messages'][0]['id'];
			} elseif (is_array($responseData) && isset($responseData['error']['message'])) {
				$errorMessage = $responseData['error']['message'];
			} else {
				$errorMessage = 'Unexpected response from WhatsApp API: ' . $responseBody;
			}
		}

		$this->logAttempt($toNumber, $templateName, $messageBody, $messageId, $success ? 'sent' : 'failed', $errorMessage, $relatedCrmId, $relatedModule);

		if (!$success) {
			return array('success' => false, 'message_id' => null, 'error' => $errorMessage);
		}
		return array('success' => true, 'message_id' => $messageId, 'error' => null);
	}

	/**
	 * Function to write a row to vtiger_whatsappnotifier_log for every send attempt.
	 */
	private function logAttempt($toNumber, $templateName, $messageBody, $messageId, $status, $errorMessage, $relatedCrmId = null, $relatedModule = null) {
		$adb = PearDatabase::getInstance();
		$adb->pquery(
			'INSERT INTO vtiger_whatsappnotifier_log
				(to_number, template_name, message_body, provider_message_id, status, error_message, created_time, related_crmid, related_module)
				VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
			array($toNumber, $templateName, $messageBody, $messageId, $status, $errorMessage, date('Y-m-d H:i:s'), $relatedCrmId, $relatedModule)
		);
	}
}
