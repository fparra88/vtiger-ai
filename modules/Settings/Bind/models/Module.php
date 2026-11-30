<?php
/*+***********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.0
 * ("License"); You may not use this file except in compliance with the License
 *************************************************************************************/

class Settings_Bind_Module_Model extends Settings_Vtiger_Module_Model {

	var $baseTable = 'vtiger_bind_config';
	var $baseIndex = 'id';
	var $nameFields = array();
	var $listFields = array('api_base_url' => 'API Base URL', 'isactive' => 'Active');
	var $name = 'Bind';

	/**
	 * Function to get editable fields from this module
	 * @return <Array> list of editable fields
	 */
	public function getEditableFields() {
		$fieldsList = array(
				array('name' => 'api_key',		'label' => 'API Key',		'type' => 'password'),
				array('name' => 'api_base_url',	'label' => 'API Base URL',	'type' => 'text'),
				array('name' => 'isactive',		'label' => 'Active',		'type' => 'radio'),
		);

		$fieldModelsList = array();
		foreach ($fieldsList as $fieldInfo) {
			$fieldModelsList[$fieldInfo['name']] = Settings_Bind_Field_Model::getInstanceByRow($fieldInfo);
		}
		return $fieldModelsList;
	}

	/**
	 * Function to get Create view url
	 * @return <String> Url
	 */
	public function getCreateRecordUrl() {
		return 'index.php?module='.$this->getName().'&parent='.$this->getParentName().'&view=Edit';
	}

	/**
	 * Function to get List view url (not implemented in this lightweight skeleton -
	 * this module only has a single static config record edited directly)
	 * @return <String> Url
	 */
	public function getListViewUrl() {
		return 'index.php?module='.$this->getName().'&parent='.$this->getParentName().'&view=Edit';
	}

	/**
	 * Function to delete records
	 * @param <Array> $recordIdsList
	 * @return <Boolean> true/false
	 */
	public static function deleteRecords($recordIdsList = array()) {
		if ($recordIdsList) {
			$db = PearDatabase::getInstance();
			$query = 'DELETE FROM vtiger_bind_config WHERE id IN (' . generateQuestionMarks($recordIdsList). ')';
			$db->pquery($query, $recordIdsList);
			return true;
		}
		return false;
	}
}
