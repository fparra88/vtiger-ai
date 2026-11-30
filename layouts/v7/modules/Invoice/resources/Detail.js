/*+***********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.0
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is: vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 *************************************************************************************/

Inventory_Detail_Js("Invoice_Detail_Js",{

	/**
	 * Calls the Bind invoicing integration (modules/Bind/) for this invoice and
	 * reloads the page so the bind_status/bind_invoice_id fields and the related
	 * Documents (PDF/XML) reflect the result. Duplicate-send protection is enforced
	 * server-side in Bind_InvoiceSync_Model::sendInvoice(); this is only the trigger.
	 * Static (2nd arg) because the detail-view link calls Invoice_Detail_Js.triggerSendToBind().
	 */
	triggerSendToBind: function(recordId) {
		var confirmMessage = app.vtranslate('JS_SEND_TO_BIND_CONFIRMATION');
		app.helper.showConfirmationBox({'message' : confirmMessage}).then(function() {
			app.helper.showProgress();
			app.request.post({data: {module: 'Bind', action: 'SendInvoice', record: recordId}}).then(function(err, data) {
				app.helper.hideProgress();
				var result = (data && data.result) ? data.result : {};
				var isError = !!err || result.status === 'error';
				var message = result.message || (err && err.message) || (isError ? 'Error al enviar la factura a Bind' : 'Factura enviada a Bind');
				if (isError) {
					app.helper.showErrorNotification({message: message});
				} else {
					app.helper.showSuccessNotification({message: message});
					window.location.reload();
				}
			});
		});
	}
},{});