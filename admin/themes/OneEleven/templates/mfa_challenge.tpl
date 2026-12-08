<!doctype html>
<html>
<head>
	<meta charset="{$encoding}" />
	<title>{'mfa_challenge_title'|lang} - {sitename}</title>
	<base href="{$config.admin_url}/" />
	<meta name="robots" content="noindex, nofollow" />
	<meta name="viewport" content="initial-scale=1.0 maximum-scale=1.0 user-scalable=no" />
	<link rel="stylesheet" href="loginstyle.php" />
	{cms_jquery exclude="jquery.ui.nestedSortable-1.3.4.js,jquery.json-2.2.js"}
	<script src="{$mfa_js}"></script>
</head>
<body id="login">
	<div id="wrapper">
		<div class="login-container">
			<div class="login-box cf"{if $error} id="error"{/if}>
				<div class="logo">
					<img src="{$config.admin_url}/themes/OneEleven/images/layout/cmsms_login_logo.png" width="180" height="36" alt="CMS Made Simple" />
				</div>
				<header>
					<h1>{'mfa_challenge_title'|lang}</h1>
				</header>
				{* Do not list enrolled factors here (avoids disclosing which MFA methods are active). *}
				<p>{'mfa_challenge_help'|lang}</p>
				{if $error}
					<div class="message error">{$error}</div>
				{/if}
				{if $code_enabled}
				<form method="post" action="mfa_challenge.php">
					<fieldset>
						<label for="mfa_code">{'mfa_code_label'|lang}</label>
						<input id="mfa_code" name="mfa_code" type="text" inputmode="text" autocomplete="one-time-code" maxlength="32" class="focus" />
						<input class="loginsubmit" name="mfa_verify" type="submit" value="{'submit'|lang}" />
						<input class="loginsubmit" name="mfa_cancel" type="submit" value="{'cancel'|lang}" />
					</fieldset>
				</form>
				{else}
				<form method="post" action="mfa_challenge.php">
					<fieldset>
						<input class="loginsubmit" name="mfa_cancel" type="submit" value="{'cancel'|lang}" />
					</fieldset>
				</form>
				{/if}
				{if $webauthn_enabled}
				<p>
					<button type="button" class="loginsubmit" id="mfa-wa-assert">{'mfa_use_passkey'|lang}</button>
				</p>
				<p class="warning" id="mfa-wa-hint" hidden>{'mfa_error_cancelled'|lang}</p>
				<script>
				document.getElementById('mfa-wa-assert').addEventListener('click', function () {
					CMSMS_MFA.assertPasskey('mfa_challenge.php?wa=options', 'mfa_challenge.php', function (err) {
						var hint = document.getElementById('mfa-wa-hint');
						if (!hint) return;
						hint.hidden = false;
						hint.textContent = err || '{'mfa_error_verify_failed'|lang}';
					});
				});
				</script>
				{/if}
			</div>
		</div>
	</div>
</body>
</html>
