<?php
/*+***********************************************************************************
 * Module model for the (non-entity) WhatsAppTemplates module.
 *************************************************************************************/

class WhatsAppTemplates_Module_Model extends Vtiger_Module_Model {

	public function getDefaultUrl() {
		return 'index.php?module=' . $this->get('name') . '&view=List';
	}

	public function getListViewUrl() {
		return $this->getDefaultUrl();
	}

	public function getListViewUrlWithAllFilter() {
		return $this->getDefaultUrl();
	}

	public function getDefaultCustomFilter() {
		return false;
	}

	public function getSideBarLinks($linkParams) {
		return array('SIDEBARLINK' => array(), 'SIDEBARWIDGET' => array());
	}

	public function getModuleBasicLinks() {
		return array();
	}

	public function getSettingLinks() {
		return array();
	}

	public function isPermitted($actionName) {
		return is_admin(Users_Record_Model::getCurrentUserModel());
	}
}
