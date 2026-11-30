{strip}
	<div class="listViewPageDiv content-area full-width" id="waTemplatesPage" style="padding: 15px;"
		data-app-id-configured="{if $APP_ID_CONFIGURED}1{else}0{/if}">
		{if !$PROVIDER_CONFIGURED}
			<div class="alert alert-warning">{vtranslate('LBL_PROVIDER_NOT_CONFIGURED', 'WhatsAppTemplates')}
				<a href="index.php?module=WhatsAppNotifier&parent=Settings&view=Edit">{vtranslate('LBL_OPEN_PROVIDER_SETTINGS', 'WhatsAppTemplates')}</a>
			</div>
		{/if}
		<div id="waTplMessage" class="alert" style="display:none;"></div>
		<p class="text-muted">
			{vtranslate('LBL_LAST_SYNC', 'WhatsAppTemplates')}:
			{if $LAST_SYNC}{Vtiger_Util_Helper::formatDateTimeIntoDayString($LAST_SYNC)}{else}{vtranslate('LBL_NEVER', 'WhatsAppTemplates')}{/if}
		</p>

		<div class="table-container">
			<table class="table table-bordered listViewEntriesTable">
				<thead>
					<tr class="listViewHeaders">
						<th>{vtranslate('LBL_NAME', 'WhatsAppTemplates')}</th>
						<th>{vtranslate('LBL_LANGUAGE', 'WhatsAppTemplates')}</th>
						<th>{vtranslate('LBL_CATEGORY', 'WhatsAppTemplates')}</th>
						<th>{vtranslate('LBL_STATUS', 'WhatsAppTemplates')}</th>
						<th>{vtranslate('LBL_PREVIEW', 'WhatsAppTemplates')}</th>
						<th style="width:90px;">{vtranslate('LBL_ACTIONS', 'WhatsAppTemplates')}</th>
					</tr>
				</thead>
				<tbody>
					{foreach item=TPL from=$TEMPLATES}
						<tr class="listViewEntries">
							<td><strong>{$TPL.name|escape}</strong></td>
							<td>{$TPL.language|escape}</td>
							<td>{$TPL.category|escape}</td>
							<td>
								{assign var=STATUS_CLASS value='label-default'}
								{if $TPL.status eq 'APPROVED'}{assign var=STATUS_CLASS value='label-success'}
								{elseif $TPL.status eq 'PENDING' || $TPL.status eq 'IN_APPEAL'}{assign var=STATUS_CLASS value='label-warning'}
								{elseif $TPL.status eq 'REJECTED' || $TPL.status eq 'DISABLED' || $TPL.status eq 'PAUSED'}{assign var=STATUS_CLASS value='label-danger'}{/if}
								<span class="label {$STATUS_CLASS}">{$TPL.status|escape}</span>
								{if $TPL.rejected_reason}<br><small class="text-muted">{$TPL.rejected_reason|escape}</small>{/if}
							</td>
							<td style="max-width:420px;">
								{foreach item=COMP from=$TPL.components}
									{if $COMP.type eq 'HEADER'}
										<div><strong>{if $COMP.format eq 'TEXT'}{$COMP.text|escape}{else}[{$COMP.format|escape}]{/if}</strong></div>
									{elseif $COMP.type eq 'BODY'}
										<div style="white-space:pre-wrap;">{$COMP.text|escape}</div>
									{elseif $COMP.type eq 'FOOTER'}
										<div class="text-muted"><small>{$COMP.text|escape}</small></div>
									{elseif $COMP.type eq 'BUTTONS'}
										<div style="margin-top:4px;">
											{foreach item=BTN from=$COMP.buttons}
												<span class="label label-info" style="margin-right:3px;">{if $BTN.text}{$BTN.text|escape}{else}{$BTN.type|escape}{/if}</span>
											{/foreach}
										</div>
									{/if}
								{/foreach}
							</td>
							<td>
								<button class="btn btn-danger btn-sm waTplDeleteButton" type="button" data-name="{$TPL.name|escape}">
									<i class="fa fa-trash"></i>&nbsp;{vtranslate('LBL_DELETE', 'WhatsAppTemplates')}
								</button>
							</td>
						</tr>
					{foreachelse}
						<tr><td colspan="6" class="text-center">{vtranslate('LBL_NO_TEMPLATES', 'WhatsAppTemplates')}</td></tr>
					{/foreach}
				</tbody>
			</table>
		</div>
	</div>

	{* ---------- Create template modal ---------- *}
	<div class="modal fade" id="waTplModal" tabindex="-1" role="dialog" aria-hidden="true">
		<div class="modal-dialog modal-lg">
			<div class="modal-content">
				<form id="waTplForm" autocomplete="off">
					<div class="modal-header">
						<button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
						<h4 class="modal-title">{vtranslate('LBL_NEW_TEMPLATE', 'WhatsAppTemplates')}</h4>
					</div>
					<div class="modal-body">
						<div id="waTplFormMessage" class="alert alert-danger" style="display:none;"></div>

						<div class="row">
							<div class="col-sm-5 form-group">
								<label>{vtranslate('LBL_NAME', 'WhatsAppTemplates')} *</label>
								<input type="text" class="form-control" name="name" maxlength="512" placeholder="promo_navidad" />
								<small class="text-muted">{vtranslate('LBL_NAME_HELP', 'WhatsAppTemplates')}</small>
							</div>
							<div class="col-sm-3 form-group">
								<label>{vtranslate('LBL_LANGUAGE', 'WhatsAppTemplates')} *</label>
								<select class="form-control" name="language">
									<option value="es">es</option>
									<option value="es_MX">es_MX</option>
									<option value="es_AR">es_AR</option>
									<option value="es_ES">es_ES</option>
									<option value="en_US">en_US</option>
									<option value="pt_BR">pt_BR</option>
								</select>
							</div>
							<div class="col-sm-4 form-group">
								<label>{vtranslate('LBL_CATEGORY', 'WhatsAppTemplates')} *</label>
								<select class="form-control" name="category">
									<option value="MARKETING">MARKETING</option>
									<option value="UTILITY">UTILITY</option>
								</select>
							</div>
						</div>

						<div class="well well-sm">
							<div class="form-group">
								<label>{vtranslate('LBL_HEADER', 'WhatsAppTemplates')}</label>
								<select class="form-control" name="header_type" id="waTplHeaderType">
									<option value="NONE">{vtranslate('LBL_NONE', 'WhatsAppTemplates')}</option>
									<option value="TEXT">{vtranslate('LBL_TEXT', 'WhatsAppTemplates')}</option>
									<option value="IMAGE">{vtranslate('LBL_IMAGE', 'WhatsAppTemplates')} (JPG/PNG)</option>
									<option value="VIDEO">{vtranslate('LBL_VIDEO', 'WhatsAppTemplates')} (MP4)</option>
									<option value="DOCUMENT">{vtranslate('LBL_DOCUMENT', 'WhatsAppTemplates')} (PDF)</option>
								</select>
							</div>
							<div class="form-group waTplHeaderText" style="display:none;">
								<input type="text" class="form-control" name="header_text" maxlength="60" placeholder="{vtranslate('LBL_HEADER_TEXT', 'WhatsAppTemplates')}" />
								<input type="text" class="form-control waTplHeaderExample" name="header_example" style="margin-top:5px;display:none;" placeholder="{vtranslate('LBL_EXAMPLE_FOR_VARIABLE', 'WhatsAppTemplates')} {literal}{{1}}{/literal}" />
							</div>
							<div class="form-group waTplHeaderMedia" style="display:none;">
								<input type="file" id="waTplHeaderFile" />
								<input type="hidden" name="header_handle" id="waTplHeaderHandle" />
								<small class="text-muted" id="waTplHeaderMediaStatus">{vtranslate('LBL_HEADER_MEDIA_HELP', 'WhatsAppTemplates')}</small>
							</div>
						</div>

						<div class="form-group">
							<label>{vtranslate('LBL_BODY', 'WhatsAppTemplates')} *</label>
							<textarea class="form-control" name="body" id="waTplBody" rows="5" maxlength="1024"></textarea>
							<small class="text-muted">{vtranslate('LBL_BODY_HELP', 'WhatsAppTemplates')}</small>
							<div id="waTplBodyExamples" style="margin-top:6px;"></div>
						</div>

						<div class="form-group">
							<label>{vtranslate('LBL_FOOTER', 'WhatsAppTemplates')}</label>
							<input type="text" class="form-control" name="footer" maxlength="60" />
						</div>

						<div class="form-group">
							<label>{vtranslate('LBL_BUTTONS', 'WhatsAppTemplates')}</label>
							<div id="waTplButtons"></div>
							<div class="btn-group" style="margin-top:6px;">
								<button type="button" class="btn btn-default btn-sm waTplAddBtn" data-type="QUICK_REPLY">+ {vtranslate('LBL_BTN_QUICK_REPLY', 'WhatsAppTemplates')}</button>
								<button type="button" class="btn btn-default btn-sm waTplAddBtn" data-type="URL">+ URL</button>
								<button type="button" class="btn btn-default btn-sm waTplAddBtn" data-type="PHONE_NUMBER">+ {vtranslate('LBL_BTN_PHONE', 'WhatsAppTemplates')}</button>
								<button type="button" class="btn btn-default btn-sm waTplAddBtn" data-type="COPY_CODE">+ {vtranslate('LBL_BTN_COPY_CODE', 'WhatsAppTemplates')}</button>
							</div>
						</div>
					</div>
					<div class="modal-footer">
						<button type="button" class="btn btn-default" data-dismiss="modal">{vtranslate('LBL_CANCEL', 'WhatsAppTemplates')}</button>
						<button type="submit" class="btn btn-success" id="waTplSubmit">{vtranslate('LBL_SUBMIT_TO_META', 'WhatsAppTemplates')}</button>
					</div>
				</form>
			</div>
		</div>
	</div>
{/strip}
