/*+***********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.0
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 *************************************************************************************/

Inventory_Detail_Js("Invoice_Detail_Js",{

	/**
	 * Calls the Bind invoicing integration (modules/Bind/) for this invoice and
	 * reloads the detail view so the new bind_status/bind_invoice_id custom
	 * fields and the Documents related list (PDF/XML) reflect the result.
	 * Idempotency/duplicate-send protection is enforced server-side in
	 * Bind_InvoiceSync_Model::sendInvoice() - this is only the UI trigger.
	 */
	triggerSendToBind: function(recordId) {
		var message = app.vtranslate('JS_SEND_TO_BIND_CONFIRMATION');
		Vtiger_Helper_Js.showConfirmationBox({'message' : message}).then(function() {
			var params = {
				url: 'index.php',
				data: {
					module: 'Bind',
					action: 'SendInvoice',
					record: recordId
				}
			};
			var progressIndicatorElement = jQuery.progressIndicator();

			AppConnector.request(params).then(
				function(data) {
					progressIndicatorElement.progressIndicator({'mode' : 'hide'});
					var result = (data && data.result) ? data.result : {};
					var isError = (data && data.success === false) || result.status === 'error';
					Vtiger_Helper_Js.showPnotify({
						text: result.message || (isError ? 'Error al enviar la factura a Bind' : 'Factura enviada a Bind'),
						type: isError ? 'error' : 'success',
						delay: '3000'
					});
					if (!isError) {
						window.location.reload();
					}
				},
				function(error) {
					progressIndicatorElement.progressIndicator({'mode' : 'hide'});
					Vtiger_Helper_Js.showPnotify({ text: 'Error al enviar la factura a Bind (fallo de red)', type: 'error', delay: '3000' });
				}
			);
		});
	}
},{});
