<?php
/*+***********************************************************************************
 * WhatsApp templates list (Tools menu). Reads from the local cache; the "Sync" button
 * refreshes it from Meta. Admin only.
 *************************************************************************************/

require_once 'modules/WhatsAppTemplates/models/Template.php';

class WhatsAppTemplates_List_View extends Vtiger_Index_View {

	public function requiresPermission(Vtiger_Request $request) {
		return array();
	}

	public function checkPermission(Vtiger_Request $request) {
		if (!is_admin(Users_Record_Model::getCurrentUserModel())) {
			throw new AppException(vtranslate('LBL_PERMISSION_DENIED'));
		}
		return true;
	}

	public function process(Vtiger_Request $request) {
		$moduleName = $request->getModule();
		$viewer = $this->getViewer($request);

		$providerConfigured = true;
		$appIdConfigured = false;
		try {
			$provider = WhatsAppNotifier_MetaCloudAPIProvider_Model::getInstance();
			$appIdConfigured = (bool) $provider->getAppId();
		} catch (Exception $e) {
			$providerConfigured = false;
		}

		$viewer->assign('MODULE', $moduleName);
		$viewer->assign('TEMPLATES', WhatsAppTemplates_Template_Model::getAll());
		$viewer->assign('LAST_SYNC', WhatsAppTemplates_Template_Model::getLastSyncTime());
		$viewer->assign('PROVIDER_CONFIGURED', $providerConfigured);
		$viewer->assign('APP_ID_CONFIGURED', $appIdConfigured);
		$viewer->view('ListViewContents.tpl', $moduleName);
	}
	// Vtiger_Index_View::getHeaderScripts() already loads
	// layouts/v7/modules/WhatsAppTemplates/resources/WhatsAppTemplates.js
}
