<?php
/*+***********************************************************************************
 * AJAX endpoint for the "Verificar estatus" action on the Invoice detail view -
 * resolves an invoice left in 'pending'/'needs_verification' by consulting Bind
 * for the real outcome, instead of blindly resending. Reachable at
 * index.php?module=Bind&action=VerifyInvoiceStatus.
 *************************************************************************************/

require_once 'modules/Bind/BindInvoiceSync.php';

class Bind_VerifyInvoiceStatus_Action extends Vtiger_Action_Controller {

	public function requiresPermission(Vtiger_Request $request) {
		return array();
	}

	public function process(Vtiger_Request $request) {
		$response = new Vtiger_Response();
		try {
			$invoiceId = (int) $request->get('record');
			if (!$invoiceId) {
				throw new Exception('Missing invoice record id.');
			}

			$result = Bind_InvoiceSync_Model::verifyStatus($invoiceId);
			$response->setResult($result);
		} catch (Exception $e) {
			$response->setError('BIND_VERIFY_ERROR', $e->getMessage());
		}
		$response->emit();
	}

	public function validateRequest(Vtiger_Request $request) {
		$request->validateWriteAccess();
	}
}
