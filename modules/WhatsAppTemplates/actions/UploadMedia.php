<?php
/*+***********************************************************************************
 * Uploads the sample media of a template header (image / video / document) to Meta
 * through the Resumable Upload API and returns the resulting header handle.
 * Admin only.
 *************************************************************************************/

require_once 'modules/WhatsAppNotifier/providers/MetaCloudAPIProvider.php';

class WhatsAppTemplates_UploadMedia_Action extends Vtiger_Action_Controller {

	// Meta limits: image 5MB, video 16MB, document 100MB. Types accepted for samples.
	private static $allowed = array(
		'IMAGE' => array('mimes' => array('image/jpeg', 'image/png'), 'max' => 5242880),
		'VIDEO' => array('mimes' => array('video/mp4', 'video/3gpp'), 'max' => 16777216),
		'DOCUMENT' => array('mimes' => array('application/pdf'), 'max' => 104857600),
	);

	public function checkPermission(Vtiger_Request $request) {
		if (!is_admin(Users_Record_Model::getCurrentUserModel())) {
			throw new AppException(vtranslate('LBL_PERMISSION_DENIED'));
		}
		return true;
	}

	public function validateRequest(Vtiger_Request $request) {
		$request->validateWriteAccess();
	}

	public function process(Vtiger_Request $request) {
		$response = new Vtiger_Response();
		try {
			$format = strtoupper((string) $request->getRaw('format'));
			if (!isset(self::$allowed[$format])) {
				throw new Exception(vtranslate('LBL_INVALID_HEADER', 'WhatsAppTemplates'));
			}
			if (empty($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($_FILES['file']['tmp_name'])) {
				throw new Exception(vtranslate('LBL_UPLOAD_FAILED', 'WhatsAppTemplates'));
			}
			$rules = self::$allowed[$format];
			if ($_FILES['file']['size'] > $rules['max']) {
				throw new Exception(vtranslate('LBL_FILE_TOO_LARGE', 'WhatsAppTemplates'));
			}
			// Detect the real type from the content, never trust the client MIME.
			$finfo = new finfo(FILEINFO_MIME_TYPE);
			$mime = $finfo->file($_FILES['file']['tmp_name']);
			if (!in_array($mime, $rules['mimes'], true)) {
				throw new Exception(vtranslate('LBL_INVALID_FILE_TYPE', 'WhatsAppTemplates') . ': ' . implode(', ', $rules['mimes']));
			}

			$provider = WhatsAppNotifier_MetaCloudAPIProvider_Model::getInstance();
			$result = $provider->uploadSampleMedia($_FILES['file']['tmp_name'], $mime);
			if ($result['success']) {
				$response->setResult(array('handle' => $result['handle']));
			} else {
				$response->setError(0, $result['error']);
			}
		} catch (Exception $e) {
			$response->setError(0, $e->getMessage());
		}
		$response->emit();
	}
}
