<?php
/*+***********************************************************************************
 * Template model: local cache of the Meta message templates + the logic that talks
 * to the Meta provider to sync / create / delete them.
 *************************************************************************************/

require_once 'modules/WhatsAppTemplates/WhatsAppTemplates.php';
require_once 'modules/WhatsAppNotifier/providers/MetaCloudAPIProvider.php';

class WhatsAppTemplates_Template_Model {

	const HEADER_FORMATS = array('TEXT', 'IMAGE', 'VIDEO', 'DOCUMENT');
	const CATEGORIES = array('MARKETING', 'UTILITY');

	public static function getAll() {
		WhatsAppTemplates::createTablesIfNeeded();
		$adb = PearDatabase::getInstance();
		$result = $adb->pquery('SELECT * FROM vtiger_whatsapp_templates ORDER BY name, language', array());
		$rows = array();
		while ($row = $adb->fetch_array($result)) {
			$components = json_decode($row['components'], true);
			$row['components'] = is_array($components) ? $components : array();
			$rows[] = $row;
		}
		return $rows;
	}

	/**
	 * Approved templates grouped by name, for the selectors of the cron jobs and
	 * the workflow task: array(name => array(language, ...)).
	 */
	public static function getApprovedList() {
		WhatsAppTemplates::createTablesIfNeeded();
		$adb = PearDatabase::getInstance();
		$result = $adb->pquery("SELECT name, language FROM vtiger_whatsapp_templates WHERE status = 'APPROVED' ORDER BY name, language", array());
		$list = array();
		while ($row = $adb->fetch_array($result)) {
			$list[$row['name']][] = $row['language'];
		}
		return $list;
	}

	/**
	 * Refreshes the local cache from Meta. Rows no longer in Meta are removed.
	 * @return Array ['success'=>bool, 'count'=>int, 'error'=>?String]
	 */
	public static function sync() {
		WhatsAppTemplates::createTablesIfNeeded();
		$provider = WhatsAppNotifier_MetaCloudAPIProvider_Model::getInstance();
		$response = $provider->listTemplates();
		if (!$response['success']) {
			return array('success' => false, 'count' => 0, 'error' => $response['error']);
		}

		$adb = PearDatabase::getInstance();
		$now = date('Y-m-d H:i:s');
		$seen = array();
		foreach ($response['templates'] as $template) {
			if (empty($template['name']) || empty($template['language'])) {
				continue;
			}
			$adb->pquery(
				'INSERT INTO vtiger_whatsapp_templates (meta_id, name, language, category, status, rejected_reason, components, synced_time)
					VALUES (?, ?, ?, ?, ?, ?, ?, ?)
					ON DUPLICATE KEY UPDATE meta_id = VALUES(meta_id), category = VALUES(category), status = VALUES(status),
						rejected_reason = VALUES(rejected_reason), components = VALUES(components), synced_time = VALUES(synced_time)',
				array(
					isset($template['id']) ? $template['id'] : null,
					$template['name'],
					$template['language'],
					isset($template['category']) ? $template['category'] : null,
					isset($template['status']) ? $template['status'] : null,
					(isset($template['rejected_reason']) && $template['rejected_reason'] !== 'NONE') ? $template['rejected_reason'] : null,
					json_encode(isset($template['components']) ? $template['components'] : array()),
					$now,
				)
			);
			$seen[] = $template['name'] . '|' . $template['language'];
		}

		// Remove cached rows that no longer exist in Meta.
		$cached = $adb->pquery('SELECT id, name, language FROM vtiger_whatsapp_templates', array());
		while ($row = $adb->fetch_array($cached)) {
			if (!in_array($row['name'] . '|' . $row['language'], $seen, true)) {
				$adb->pquery('DELETE FROM vtiger_whatsapp_templates WHERE id = ?', array($row['id']));
			}
		}
		return array('success' => true, 'count' => count($seen), 'error' => null);
	}

	public static function getLastSyncTime() {
		WhatsAppTemplates::createTablesIfNeeded();
		$adb = PearDatabase::getInstance();
		$result = $adb->pquery('SELECT MAX(synced_time) AS t FROM vtiger_whatsapp_templates', array());
		return $adb->num_rows($result) ? $adb->query_result($result, 0, 't') : null;
	}

	/**
	 * Counts the {{n}} placeholders of a text and checks they are {{1}}..{{n}} in order.
	 * @return Int|false number of variables, or false when numbering is invalid
	 */
	public static function countVariables($text) {
		preg_match_all('/\{\{(\d+)\}\}/', $text, $matches);
		$unique = array_values(array_unique(array_map('intval', $matches[1])));
		sort($unique);
		foreach ($unique as $index => $number) {
			if ($number !== $index + 1) {
				return false;
			}
		}
		return count($unique);
	}

	private static function val(array $data, $key) {
		return isset($data[$key]) && is_scalar($data[$key]) ? trim((string) $data[$key]) : '';
	}

	/**
	 * Builds the Meta "components" array from the (untrusted) form data, validating
	 * everything. Throws Exception with a user-facing message on invalid input.
	 * @param Array $data keys: header_type, header_text, header_example, header_handle,
	 *   body, body_examples (array), footer, buttons (array of arrays)
	 */
	public static function buildComponents(array $data) {
		$m = 'WhatsAppTemplates';
		$components = array();

		$headerType = strtoupper(self::val($data, 'header_type'));
		if ($headerType !== '' && $headerType !== 'NONE') {
			if (!in_array($headerType, self::HEADER_FORMATS, true)) {
				throw new Exception(vtranslate('LBL_INVALID_HEADER', $m));
			}
			$header = array('type' => 'HEADER', 'format' => $headerType);
			if ($headerType === 'TEXT') {
				$text = self::val($data, 'header_text');
				if ($text === '' || mb_strlen($text) > 60) {
					throw new Exception(vtranslate('LBL_INVALID_HEADER', $m));
				}
				$vars = self::countVariables($text);
				if ($vars === false || $vars > 1) {
					throw new Exception(vtranslate('LBL_INVALID_HEADER_VARIABLES', $m));
				}
				$header['text'] = $text;
				if ($vars === 1) {
					$example = self::val($data, 'header_example');
					if ($example === '') {
						throw new Exception(vtranslate('LBL_EXAMPLE_REQUIRED', $m));
					}
					$header['example'] = array('header_text' => array($example));
				}
			} else {
				$handle = self::val($data, 'header_handle');
				if ($handle === '') {
					throw new Exception(vtranslate('LBL_HEADER_MEDIA_REQUIRED', $m));
				}
				$header['example'] = array('header_handle' => array($handle));
			}
			$components[] = $header;
		}

		$body = self::val($data, 'body');
		if ($body === '' || mb_strlen($body) > 1024) {
			throw new Exception(vtranslate('LBL_INVALID_BODY', $m));
		}
		$vars = self::countVariables($body);
		if ($vars === false) {
			throw new Exception(vtranslate('LBL_INVALID_BODY_VARIABLES', $m));
		}
		$bodyComponent = array('type' => 'BODY', 'text' => $body);
		if ($vars > 0) {
			$examples = array();
			$given = (isset($data['body_examples']) && is_array($data['body_examples'])) ? array_values($data['body_examples']) : array();
			for ($i = 0; $i < $vars; $i++) {
				$example = (isset($given[$i]) && is_scalar($given[$i])) ? trim((string) $given[$i]) : '';
				if ($example === '') {
					throw new Exception(vtranslate('LBL_EXAMPLE_REQUIRED', $m));
				}
				$examples[] = $example;
			}
			$bodyComponent['example'] = array('body_text' => array($examples));
		}
		$components[] = $bodyComponent;

		$footer = self::val($data, 'footer');
		if ($footer !== '') {
			if (mb_strlen($footer) > 60) {
				throw new Exception(vtranslate('LBL_INVALID_FOOTER', $m));
			}
			$components[] = array('type' => 'FOOTER', 'text' => $footer);
		}

		$buttons = array();
		$inputButtons = (isset($data['buttons']) && is_array($data['buttons'])) ? $data['buttons'] : array();
		if (count($inputButtons) > 10) {
			throw new Exception(vtranslate('LBL_TOO_MANY_BUTTONS', $m));
		}
		foreach ($inputButtons as $button) {
			if (!is_array($button)) {
				throw new Exception(vtranslate('LBL_INVALID_BUTTON', $m));
			}
			$type = strtoupper(self::val($button, 'type'));
			$text = self::val($button, 'text');
			if ($type === 'COPY_CODE') {
				$example = self::val($button, 'example');
				if ($example === '' || mb_strlen($example) > 15) {
					throw new Exception(vtranslate('LBL_INVALID_BUTTON', $m));
				}
				$buttons[] = array('type' => 'COPY_CODE', 'example' => $example);
				continue;
			}
			if ($text === '' || mb_strlen($text) > 25) {
				throw new Exception(vtranslate('LBL_INVALID_BUTTON', $m));
			}
			switch ($type) {
				case 'QUICK_REPLY':
					$buttons[] = array('type' => 'QUICK_REPLY', 'text' => $text);
					break;
				case 'URL':
					$url = self::val($button, 'url');
					$urlCheck = str_replace('{{1}}', 'x', $url);
					if (!preg_match('#^https?://#i', $url) || !filter_var($urlCheck, FILTER_VALIDATE_URL) || mb_strlen($url) > 2000) {
						throw new Exception(vtranslate('LBL_INVALID_BUTTON_URL', $m));
					}
					$item = array('type' => 'URL', 'text' => $text, 'url' => $url);
					if (strpos($url, '{{') !== false) {
						// Meta only accepts a single {{1}} placeholder, at the end of the URL.
						if (substr($url, -5) !== '{{1}}' || substr_count($url, '{{') !== 1) {
							throw new Exception(vtranslate('LBL_INVALID_BUTTON_URL', $m));
						}
						$example = self::val($button, 'example');
						if ($example === '') {
							throw new Exception(vtranslate('LBL_EXAMPLE_REQUIRED', $m));
						}
						$item['example'] = array(str_replace('{{1}}', $example, $url));
					}
					$buttons[] = $item;
					break;
				case 'PHONE_NUMBER':
					$phone = preg_replace('/[^0-9+]/', '', self::val($button, 'phone_number'));
					if (!preg_match('/^\+?[0-9]{7,20}$/', $phone)) {
						throw new Exception(vtranslate('LBL_INVALID_BUTTON_PHONE', $m));
					}
					$buttons[] = array('type' => 'PHONE_NUMBER', 'text' => $text, 'phone_number' => $phone);
					break;
				default:
					throw new Exception(vtranslate('LBL_INVALID_BUTTON', $m));
			}
		}
		if (!empty($buttons)) {
			$components[] = array('type' => 'BUTTONS', 'buttons' => $buttons);
		}

		return $components;
	}

	/**
	 * Validates and creates the template in Meta, then refreshes the cache.
	 * @return Array ['success'=>bool, 'error'=>?String]
	 */
	public static function create($name, $language, $category, array $formData) {
		$m = 'WhatsAppTemplates';
		if (!preg_match('/^[a-z0-9_]{1,512}$/', $name)) {
			throw new Exception(vtranslate('LBL_INVALID_NAME', $m));
		}
		if (!preg_match('/^[a-z]{2,3}(_[A-Z]{2})?$/', $language)) {
			throw new Exception(vtranslate('LBL_INVALID_LANGUAGE', $m));
		}
		if (!in_array($category, self::CATEGORIES, true)) {
			throw new Exception(vtranslate('LBL_INVALID_CATEGORY', $m));
		}
		$components = self::buildComponents($formData);

		$provider = WhatsAppNotifier_MetaCloudAPIProvider_Model::getInstance();
		$response = $provider->createTemplate($name, $language, $category, $components);
		if (!$response['success']) {
			return array('success' => false, 'error' => $response['error']);
		}
		self::sync();
		return array('success' => true, 'error' => null);
	}

	/**
	 * Deletes every language version of the template in Meta and from the cache.
	 */
	public static function delete($name) {
		if (!preg_match('/^[a-z0-9_]{1,512}$/', $name)) {
			throw new Exception(vtranslate('LBL_INVALID_NAME', 'WhatsAppTemplates'));
		}
		$provider = WhatsAppNotifier_MetaCloudAPIProvider_Model::getInstance();
		$response = $provider->deleteTemplate($name);
		if (!$response['success']) {
			return array('success' => false, 'error' => $response['error']);
		}
		$adb = PearDatabase::getInstance();
		$adb->pquery('DELETE FROM vtiger_whatsapp_templates WHERE name = ?', array($name));
		return array('success' => true, 'error' => null);
	}
}
