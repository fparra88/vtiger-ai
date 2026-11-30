<?php
/*+***********************************************************************************
 * Deletes a template (all its languages) in Meta and from the local cache. Admin only.
 *************************************************************************************/

require_once 'modules/WhatsAppTemplates/models/Template.php';

class WhatsAppTemplates_Delete_Action extends Vtiger_Action_Controller {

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
			$result = WhatsAppTemplates_Template_Model::delete((string) $request->get('name'));
			if ($result['success']) {
				$response->setResult(array('deleted' => true));
			} else {
				$response->setError(0, $result['error']);
			}
		} catch (Exception $e) {
			$response->setError(0, $e->getMessage());
		}
		$response->emit();
	}
}
