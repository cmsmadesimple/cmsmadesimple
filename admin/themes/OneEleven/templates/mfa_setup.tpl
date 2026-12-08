<div class="pagecontainer">
	<div class="pageheader">{$title|escape}</div>

	{if $error}<div class="pageerrorcontainer"><div class="pageoverflow"><p class="pageerror">{$error}</p></div></div>{/if}
	{if $message}<div class="pagemcontainer"><p class="pagemessage">{$message}</p></div>{/if}

	<div class="pageoverflow">
		<p>{'mfa_setup_help'|lang}</p>
	</div>

	{if $recovery_codes}
	<div class="pageoverflow">
		<h3>{'mfa_recovery_title'|lang}</h3>
		<p class="warning">{'mfa_recovery_warning'|lang}</p>
		<ul>
		{foreach from=$recovery_codes item=code}
			<li><code>{$code|escape}</code></li>
		{/foreach}
		</ul>
	</div>
	{/if}

	<div class="pageoverflow">
		<h3>{'mfa_factors'|lang}</h3>
		{if $factors|@count == 0}
			<p>{'mfa_no_factors'|lang}</p>
		{else}
		<table class="pagetable">
			<thead>
				<tr>
					<th>{'name'|lang}</th>
					<th>{'type'|lang}</th>
					<th>{'status'|lang}</th>
					<th class="pageicon">&nbsp;</th>
				</tr>
			</thead>
			<tbody>
			{foreach from=$factors item=f}
				<tr>
					<td>{$f.label|escape}</td>
					<td>{$f.factor_type|escape}</td>
					<td>{if $f.enabled}{'enabled'|lang}{else}{'disabled'|lang}{/if}</td>
					<td>
					{if $f.enabled}
						<form method="post" action="mfa_setup.php{$urlext}" onsubmit="return confirm('{'mfa_confirm_remove'|lang|escape:'javascript'}');">
							<input type="hidden" name="{$csrf_name}" value="{$csrf_value}" />
							<input type="hidden" name="factor_id" value="{$f.id}" />
							<input type="hidden" name="confirm_remove" value="1" />
							<input type="submit" name="mfa_disable_factor" value="{'delete'|lang}" />
						</form>
					{/if}
					</td>
				</tr>
			{/foreach}
			</tbody>
		</table>
		{/if}
	</div>

	<div class="pageoverflow">
		<h3>{'mfa_enroll_totp'|lang}</h3>
		{if $enroll_secret == ''}
			<form method="post" action="mfa_setup.php{$urlext}">
				<input type="hidden" name="{$csrf_name}" value="{$csrf_value}" />
				<input type="submit" name="mfa_start_totp" value="{'mfa_start_totp'|lang}" />
			</form>
		{else}
			<p>{'mfa_scan_qr_or_secret'|lang}</p>
			{if $qr_data_uri != ''}
			<p class="mfa-totp-qr">
				<img src="{$qr_data_uri|escape}" width="180" height="180" alt="{'mfa_qr_alt'|lang}" />
			</p>
			{/if}
			<p>
				<label for="mfa_manual_secret">{'mfa_manual_secret'|lang}</label><br />
				<code id="mfa_manual_secret">{$enroll_secret|escape}</code>
			</p>
			<form method="post" action="mfa_setup.php{$urlext}">
				<input type="hidden" name="{$csrf_name}" value="{$csrf_value}" />
				<label for="totp_code">{'mfa_code_label'|lang}</label>
				<input id="totp_code" name="totp_code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="10" />
				<input type="submit" name="mfa_confirm_totp" value="{'submit'|lang}" />
			</form>
		{/if}
	</div>

	<div class="pageoverflow" id="mfa-wa-enroll"
		data-options-url="mfa_setup.php{$urlext}&amp;wa=reg_options&amp;attachment=any"
		data-post-url="mfa_setup.php{$urlext}"
		data-csrf-name="{$csrf_name|escape}"
		data-csrf-value="{$csrf_value|escape}">
		<h3>{'mfa_enroll_passkey'|lang}</h3>
		<p>{'mfa_passkey_help'|lang}</p>
		<p>
			<button type="button" id="mfa-wa-register">{'mfa_register_passkey'|lang}</button>
		</p>
		<p id="mfa-wa-setup-msg" class="pagemessage" hidden></p>
		<script src="{$mfa_js}"></script>
		<script>
		(function () {
			if (!window.jQuery) {
				return;
			}
			jQuery(document).on('click', '#mfa-wa-register', function (ev) {
				ev.preventDefault();
				var panel = document.getElementById('mfa-wa-enroll');
				var el = document.getElementById('mfa-wa-setup-msg');
				if (!window.CMSMS_MFA) {
					if (el) {
						el.hidden = false;
						el.textContent = '{'mfa_passkey_unavailable'|lang|escape:'javascript'}';
						el.className = 'pageerrorcontainer';
					}
					return false;
				}
				CMSMS_MFA.registerPasskey(
					(panel && panel.getAttribute('data-options-url')) || 'mfa_setup.php{$urlext}&wa=reg_options&attachment=any',
					(panel && panel.getAttribute('data-post-url')) || 'mfa_setup.php{$urlext}',
					(panel && panel.getAttribute('data-csrf-name')) || '{$csrf_name|escape:'javascript'}',
					(panel && panel.getAttribute('data-csrf-value')) || '{$csrf_value|escape:'javascript'}',
					function (msg) {
						if (msg && msg.indexOf('ok') === 0) {
							window.location.reload();
							return;
						}
						if (el) {
							el.hidden = false;
							el.textContent = msg || '{'mfa_passkey_register_failed'|lang|escape:'javascript'}';
							el.className = 'pageerrorcontainer';
						}
					},
					{ attachment: 'any' }
				);
				return false;
			});
		})();
		</script>
	</div>
</div>
