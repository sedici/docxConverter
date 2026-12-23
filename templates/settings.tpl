{**
 * plugins/generic/docxConverter/templates/settings.tpl
 *
 * Copyright (c) 2014-2026 Simon Fraser University
 * Copyright (c) 2003-2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * Form for journal managers to modify docxConverter plugin settings (citation style).
 *}
<script>
	$(function() {ldelim}
		// Attach the form handler.
		$('#docxConverterSettingsForm').pkpHandler('$.pkp.controllers.form.AjaxFormHandler');
	{rdelim});
</script>

<form class="pkp_form" id="docxConverterSettingsForm" method="post" action="{url router=\PKP\core\PKPApplication::ROUTE_COMPONENT op="manage" category="generic" plugin=$pluginName verb="settings" save=true}">
	{csrf}
	{include file="controllers/notification/inPlaceNotification.tpl" notificationId="docxConverterSettingsFormNotification"}

	{fbvFormArea id="docxConverterSettingsFormArea"}
		{fbvFormSection list=true title="plugins.generic.docxToJats.settings.citationStyle"}
			<p class="pkp_help">{translate key="plugins.generic.docxToJats.settings.citationStyleDescription"}</p>
			{fbvElement type="radio" id="citationStyle-apa" name="citationStyle" value="apa" checked=$citationStyle|compare:"apa" label="plugins.generic.docxToJats.settings.style.apa"}
			{fbvElement type="radio" id="citationStyle-ieee" name="citationStyle" value="ieee" checked=$citationStyle|compare:"ieee" label="plugins.generic.docxToJats.settings.style.ieee"}
		{/fbvFormSection}
	{/fbvFormArea}

	{fbvFormButtons}
</form>
