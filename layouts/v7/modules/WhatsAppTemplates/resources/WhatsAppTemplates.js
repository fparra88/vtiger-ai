/* WhatsApp templates (Tools) - list actions and "new template" form. */
jQuery(function ($) {
	var $page = $('#waTemplatesPage');
	if (!$page.length) {
		return;
	}

	function csrfData(data) {
		if (typeof csrfMagicName !== 'undefined' && typeof csrfMagicToken !== 'undefined') {
			data[csrfMagicName] = csrfMagicToken;
		}
		return data;
	}

	function showMessage($box, type, text) {
		$box.removeClass('alert-success alert-danger alert-warning').addClass('alert-' + type).text(text).show();
	}

	function callAction(action, data) {
		var params = $.extend({module: 'WhatsAppTemplates', action: action}, data || {});
		return $.ajax({url: 'index.php', type: 'POST', data: csrfData(params), dataType: 'json'});
	}

	function errorText(response) {
		return (response && response.error && response.error.message) ? response.error.message : 'Request failed';
	}

	/* ---- sync / delete ---- */
	$('#waTplSyncButton').on('click', function () {
		var $btn = $(this).prop('disabled', true);
		callAction('Sync').done(function (response) {
			if (response && response.success) {
				window.location.reload();
			} else {
				showMessage($('#waTplMessage'), 'danger', errorText(response));
			}
		}).fail(function () {
			showMessage($('#waTplMessage'), 'danger', 'Request failed');
		}).always(function () {
			$btn.prop('disabled', false);
		});
	});

	$page.on('click', '.waTplDeleteButton', function () {
		var name = $(this).data('name');
		app.helper.showConfirmationBox({message: app.vtranslate('JS_WA_TPL_CONFIRM_DELETE') + ' ' + name}).then(function () {
			callAction('Delete', {name: name}).done(function (response) {
				if (response && response.success) {
					window.location.reload();
				} else {
					showMessage($('#waTplMessage'), 'danger', errorText(response));
				}
			}).fail(function () {
				showMessage($('#waTplMessage'), 'danger', 'Request failed');
			});
		});
	});

	/* ---- create form ---- */
	var $modal = $('#waTplModal');
	var $form = $('#waTplForm');

	$('#waTplAddButton').on('click', function () {
		$form[0].reset();
		$('#waTplButtons').empty();
		$('#waTplBodyExamples').empty();
		$('#waTplHeaderHandle').val('');
		$('#waTplFormMessage').hide();
		$('#waTplHeaderType').trigger('change');
		$modal.modal('show');
	});

	$('#waTplHeaderType').on('change', function () {
		var type = $(this).val();
		$('.waTplHeaderText').toggle(type === 'TEXT');
		$('.waTplHeaderMedia').toggle(type === 'IMAGE' || type === 'VIDEO' || type === 'DOCUMENT');
		$('#waTplHeaderHandle').val('');
		$('#waTplHeaderFile').val('');
		var accept = {IMAGE: 'image/jpeg,image/png', VIDEO: 'video/mp4,video/3gpp', DOCUMENT: 'application/pdf'}[type] || '';
		$('#waTplHeaderFile').attr('accept', accept);
	});

	// A {{1}} in the header text needs an example value.
	$form.on('input', '[name="header_text"]', function () {
		$('.waTplHeaderExample').toggle(/\{\{1\}\}/.test($(this).val()));
	});

	// One example input per {{n}} variable of the body.
	$('#waTplBody').on('input', function () {
		var matches = $(this).val().match(/\{\{(\d+)\}\}/g) || [];
		var max = 0;
		$.each(matches, function (i, m) {
			max = Math.max(max, parseInt(m.replace(/\D/g, ''), 10));
		});
		var $box = $('#waTplBodyExamples');
		var current = $box.children().length;
		for (var i = current + 1; i <= max; i++) {
			$box.append('<input type="text" class="form-control waTplBodyExample" style="margin-top:4px;" placeholder="' +
				app.vtranslate('JS_WA_TPL_EXAMPLE_FOR') + ' {{' + i + '}}" />');
		}
		$box.children().slice(max).remove();
	});

	// Header media upload (sample) -> Meta header handle.
	$('#waTplHeaderFile').on('change', function () {
		var file = this.files && this.files[0];
		var $status = $('#waTplHeaderMediaStatus');
		$('#waTplHeaderHandle').val('');
		if (!file) {
			return;
		}
		if ($page.data('app-id-configured') != 1) {
			$status.text(app.vtranslate('JS_WA_TPL_APP_ID_MISSING'));
			$(this).val('');
			return;
		}
		var formData = new FormData();
		formData.append('module', 'WhatsAppTemplates');
		formData.append('action', 'UploadMedia');
		formData.append('format', $('#waTplHeaderType').val());
		formData.append('file', file);
		if (typeof csrfMagicName !== 'undefined' && typeof csrfMagicToken !== 'undefined') {
			formData.append(csrfMagicName, csrfMagicToken);
		}
		$status.text(app.vtranslate('JS_WA_TPL_UPLOADING'));
		$('#waTplSubmit').prop('disabled', true);
		$.ajax({url: 'index.php', type: 'POST', data: formData, processData: false, contentType: false, dataType: 'json'})
			.done(function (response) {
				if (response && response.success) {
					$('#waTplHeaderHandle').val(response.result.handle);
					$status.text(app.vtranslate('JS_WA_TPL_UPLOADED') + ': ' + file.name);
				} else {
					$status.text(errorText(response));
				}
			})
			.fail(function () {
				$status.text('Upload failed');
			})
			.always(function () {
				$('#waTplSubmit').prop('disabled', false);
			});
	});

	// Buttons builder
	var buttonLabels = {
		QUICK_REPLY: 'Quick reply', URL: 'URL', PHONE_NUMBER: 'Phone', COPY_CODE: 'Copy code'
	};
	$form.on('click', '.waTplAddBtn', function () {
		var type = $(this).data('type');
		if ($('#waTplButtons .waTplButton').length >= 10) {
			return;
		}
		var $row = $('<div class="waTplButton well well-sm" style="margin-bottom:5px;"></div>').attr('data-type', type);
		var html = '<div class="row"><div class="col-sm-2"><span class="label label-info">' + buttonLabels[type] + '</span></div>';
		if (type === 'COPY_CODE') {
			html += '<div class="col-sm-8"><input type="text" class="form-control" data-k="example" maxlength="15" placeholder="' + app.vtranslate('JS_WA_TPL_COUPON_EXAMPLE') + '" /></div>';
		} else {
			html += '<div class="col-sm-4"><input type="text" class="form-control" data-k="text" maxlength="25" placeholder="' + app.vtranslate('JS_WA_TPL_BUTTON_TEXT') + '" /></div>';
			if (type === 'URL') {
				html += '<div class="col-sm-4"><input type="text" class="form-control" data-k="url" placeholder="https://example.com/{{1}}" /></div>';
			} else if (type === 'PHONE_NUMBER') {
				html += '<div class="col-sm-4"><input type="text" class="form-control" data-k="phone_number" placeholder="+5215512345678" /></div>';
			}
		}
		html += '<div class="col-sm-2 text-right"><button type="button" class="btn btn-link waTplRemoveBtn"><i class="fa fa-times"></i></button></div></div>';
		if (type === 'URL') {
			html += '<div class="row waTplUrlExample" style="margin-top:4px;display:none;"><div class="col-sm-12"><input type="text" class="form-control" data-k="example" placeholder="' + app.vtranslate('JS_WA_TPL_EXAMPLE_FOR') + ' {{1}}" /></div></div>';
		}
		$row.html(html);
		$('#waTplButtons').append($row);
	});
	$form.on('click', '.waTplRemoveBtn', function () {
		$(this).closest('.waTplButton').remove();
	});
	$form.on('input', '[data-k="url"]', function () {
		$(this).closest('.waTplButton').find('.waTplUrlExample').toggle(/\{\{1\}\}/.test($(this).val()));
	});

	$form.on('submit', function (e) {
		e.preventDefault();
		var $msg = $('#waTplFormMessage').hide();
		var buttons = [];
		$('#waTplButtons .waTplButton').each(function () {
			var item = {type: $(this).attr('data-type')};
			$(this).find('[data-k]').each(function () {
				item[$(this).attr('data-k')] = $(this).val();
			});
			buttons.push(item);
		});
		var bodyExamples = [];
		$('.waTplBodyExample').each(function () {
			bodyExamples.push($(this).val());
		});
		var data = {
			name: $form.find('[name="name"]').val(),
			language: $form.find('[name="language"]').val(),
			category: $form.find('[name="category"]').val(),
			header_type: $form.find('[name="header_type"]').val(),
			header_text: $form.find('[name="header_text"]').val(),
			header_example: $form.find('[name="header_example"]').val(),
			header_handle: $('#waTplHeaderHandle').val(),
			body: $form.find('[name="body"]').val(),
			body_examples: JSON.stringify(bodyExamples),
			footer: $form.find('[name="footer"]').val(),
			buttons: JSON.stringify(buttons)
		};
		var $submit = $('#waTplSubmit').prop('disabled', true);
		callAction('Save', data).done(function (response) {
			if (response && response.success) {
				window.location.reload();
			} else {
				showMessage($msg, 'danger', errorText(response));
			}
		}).fail(function () {
			showMessage($msg, 'danger', 'Request failed');
		}).always(function () {
			$submit.prop('disabled', false);
		});
	});
});
