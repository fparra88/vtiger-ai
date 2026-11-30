<?php
/*+***********************************************************************************
 * Creates a template in Meta (it goes to review as PENDING). Admin only.
 * The "buttons" and "body_examples" fields arrive as JSON strings and are rebuilt
 * and validated server-side by WhatsAppTemplates_Template_Model::buildComponents().
 *************************************************************************************/

require_once 'modules/WhatsAppTemplates/models/Template.php';

class WhatsAppTemplates_Save_Action extends Vtiger_Action_Controller {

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
			$buttons = json_decode($request->getRaw('buttons'), true);
			$bodyExamples = json_decode($request->getRaw('body_examples'), true);

			// Text fields are taken raw: they are sent to Meta as plain text (never
			// rendered as HTML here) and Meta validates the content itself.
			$formData = array(
				'header_type' => $request->getRaw('header_type'),
				'header_text' => $request->getRaw('header_text'),
				'header_example' => $request->getRaw('header_example'),
				'header_handle' => $request->getRaw('header_handle'),
				'body' => $request->getRaw('body'),
				'body_examples' => is_array($bodyExamples) ? $bodyExamples : array(),
				'footer' => $request->getRaw('footer'),
				'buttons' => is_array($buttons) ? $buttons : array(),
			);

			$result = WhatsAppTemplates_Template_Model::create(
				trim((string) $request->getRaw('name')),
				trim((string) $request->getRaw('language')),
				strtoupper(trim((string) $request->getRaw('category'))),
				$formData
			);
			if ($result['success']) {
				$response->setResult(array('created' => true));
			} else {
				$response->setError(0, $result['error']);
			}
		} catch (Exception $e) {
			$response->setError(0, $e->getMessage());
		}
		$response->emit();
	}
}
