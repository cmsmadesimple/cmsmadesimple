<div class="pagecontainer">
	<div class="pageheader">{$title|escape}</div>
	{if $error}<div class="pageerrorcontainer"><p class="pageerror">{$error}</p></div>{/if}
	{if $message}<div class="pagemcontainer"><p class="pagemessage">{$message}</p></div>{/if}

	<div class="pageoverflow">
		<p>{'mfa_sms_help'|lang}</p>
		<p>{'mfa_sms_config_hint'|lang}</p>
		<p>{if $gateway_ready}{'mfa_sms_gateway_on'|lang}{else}{'mfa_sms_gateway_off'|lang}{/if}</p>
	</div>

	<form method="post" action="mfa_sms.php{$urlext}">
		<input type="hidden" name="{$csrf_name}" value="{$csrf_value}" />
		<div class="pageoverflow">
			<p class="pagetext"><label for="mfa_sms_enabled">{'enabled'|lang}</label></p>
			<p class="pageinput"><input type="checkbox" id="mfa_sms_enabled" name="mfa_sms_enabled" value="1"{if $enabled} checked="checked"{/if} /></p>
		</div>
		<div class="pageoverflow">
			<p class="pagetext"><label for="mfa_sms_url">Gateway URL</label></p>
			<p class="pageinput"><input type="text" id="mfa_sms_url" name="mfa_sms_url" value="{$url|escape}" size="80" /></p>
		</div>
		<div class="pageoverflow">
			<p class="pagetext"><label for="mfa_sms_from">From</label></p>
			<p class="pageinput"><input type="text" id="mfa_sms_from" name="mfa_sms_from" value="{$from|escape}" size="40" /></p>
		</div>
		<div class="pageoverflow">
			<p class="pagetext"><label for="mfa_sms_token">API token</label></p>
			<p class="pageinput"><input type="password" id="mfa_sms_token" name="mfa_sms_token" value="" size="40" autocomplete="new-password" /> {'mfa_sms_token_blank'|lang}</p>
		</div>
		<div class="pageoverflow">
			<p class="pagetext"><label for="mfa_sms_json">JSON body</label></p>
			<p class="pageinput"><input type="checkbox" id="mfa_sms_json" name="mfa_sms_json" value="1"{if $json} checked="checked"{/if} /></p>
		</div>
		<div class="pageoverflow">
			<p class="pageinput"><input type="submit" name="save_sms_prefs" value="{'submit'|lang}" /></p>
		</div>
	</form>

	<div class="pageoverflow">
		<h3>{'mfa_sms_enroll_title'|lang}</h3>
		<p>{'mfa_sms_enroll_help'|lang}</p>
		{if $has_sms_factor}<p>{'mfa_sms_already'|lang}</p>{/if}
		<form method="post" action="mfa_sms.php{$urlext}">
			<input type="hidden" name="{$csrf_name}" value="{$csrf_value}" />
			<p><label for="mfa_sms_phone">E.164 phone</label>
			<input type="text" id="mfa_sms_phone" name="mfa_sms_phone" placeholder="+4712345678" /></p>
			<p><input type="submit" name="enroll_sms" value="{'mfa_sms_enroll_btn'|lang}" /></p>
		</form>
	</div>

	<p><a href="mfa_setup.php{$urlext}">{'mfa_setup_title'|lang}</a></p>
</div>
