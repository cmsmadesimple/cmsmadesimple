<script type="text/javascript">
jQuery(document).ready(function(){
  $('.helpicon').click(function(){
    var x = $(this).attr('name');
    $('#'+x).dialog();
  });

  // Theme setUIButtons replaces data-ui-icon buttons and drops inline onclick.
  // Use cms_confirm (Confirm / Cancel) via delegated handlers instead.
  $(document).on('click', '#mfa-security-form button.mfa-action-danger', function(ev){
    ev.preventDefault();
    ev.stopPropagation();
    var $btn = $(this);
    var form = document.getElementById('mfa-security-form');
    if (!form) {
      return false;
    }
    var msg = $btn.attr('data-mfa-confirm') || '';
    var fid = $btn.attr('data-factor-id') || '';
    cms_confirm(
      msg,
      '{lang('confirm')|escape:'javascript'}',
      '{lang('confirm')|escape:'javascript'}',
      '{lang('cancel')|escape:'javascript'}'
    ).done(function(){
      form.factor_id.value = fid;
      form.confirm_remove.value = '1';
      $(form).find('input[name="mfa_disable_factor"]').remove();
      $('<input type="hidden" name="mfa_disable_factor" value="1" />').appendTo(form);
      form.submit();
    });
    return false;
  });
});
</script>

<div class="pagecontainer">
{$tab_start}

{if $manageaccount}
  {$maintab_start}
  <form method="post" action="{$formurl}">
    <input type="hidden" name="active_tab" value="maintab" />
    <div class="pageoverflow">
		<div class="pageinput">
			<input class="pagebutton" type="submit" name="submit_account" value="{lang('submit')}" />
			<input class="pagebutton" type="submit" name="cancel" value="{lang('cancel')}" />
		</div>
    </div>

    <div class="pageoverflow">
      <p class="pagetext">
        <label for="username">*{lang('name')}:</label>&nbsp;{cms_help key2='help_myaccount_username' title=lang('name')}
      </p>
      <p class="pageinput"><input type="text" id="username" name="user" maxlength="25" value="{$userobj->username}" class="standard" /></p>
    </div>

    <div class="pageoverflow">
      <p class="pagetext"><label for="password">{lang('password')}:</label>&nbsp;{cms_help key2='help_myaccount_password' title=lang('password')}</p>
      <p class="pageinput">
        <input type="password" id="password" name="password" maxlength="100" value="" />&nbsp;{lang('info_edituser_password')}
      </p>
    </div>

    <div class="pageoverflow">
      <p class="pagetext"><label for="passwordagain">{lang('passwordagain')}:</label>&nbsp;{cms_help key2='help_myaccount_passwordagain' title=lang('passwordagain')}</p>
      <p class="pageinput"><input type="password" id="passwordagain" name="passwordagain" maxlength="100" value="" class="standard" />&nbsp;{lang('info_edituser_passwordagain')}</p>
    </div>

    <div class="pageoverflow">
      <p class="pagetext"><label for="firstname">{lang('firstname')}:</label>&nbsp;{cms_help key2='help_myaccount_firstname' title=lang('firstname')}</p>
      <p class="pageinput"><input type="text" id="firstname" name="firstname" maxlength="50" value="{$userobj->firstname}" class="standard" /></p>
    </div>

    <div class="pageoverflow">
      <p class="pagetext"><label for="lastname">{lang('lastname')}:</label>&nbsp;{cms_help key2='help_myaccount_lastname' title=lang('lastname')}</p>
      <p class="pageinput"><input type="text" id="lastname" name="lastname" maxlength="50" value="{$userobj->lastname}" class="standard" /></p>
    </div>

    <div class="pageoverflow">
      <p class="pagetext"><label for="email">{lang('email')}:</label>&nbsp;{cms_help key2='help_myaccount_email' title=lang('email')}</p>
      <p class="pageinput"><input type="text" id="email" name="email" maxlength="255" value="{$userobj->email}" class="standard" /></p>
    </div>
  </form>
  {$tab_end}

  {$securitytab_start}
  <form method="post" action="{$mfa_form_url}" id="mfa-security-form">
    <input type="hidden" name="active_tab" value="securitytab" />
    <input type="hidden" name="{$mfa_csrf_name}" value="{$mfa_csrf_value}" />

    <div class="pageoverflow">
      <p>{lang('mfa_setup_help')}</p>
    </div>

    {if $mfa_recovery_codes}
    <div class="pageoverflow">
      <h3>{lang('mfa_recovery_title')}</h3>
      <p class="warning">{lang('mfa_recovery_warning')}</p>
      <ul>
      {foreach from=$mfa_recovery_codes item=code}
        <li><code>{$code|escape}</code></li>
      {/foreach}
      </ul>
    </div>
    {/if}

    <div class="pageoverflow">
      <h3>{lang('mfa_factors')}</h3>
      {if $mfa_factors|@count == 0}
        <p>{lang('mfa_no_factors')}</p>
      {else}
      {* OneEleven/NewsTargeted only auto-style input[type=submit] and :button[data-ui-icon]. *}
      <style type="text/css">
        .mfa-factor-actions {
          display: flex;
          flex-wrap: nowrap;
          gap: 0.35rem 0.5rem;
          align-items: center;
          justify-content: flex-end;
          white-space: nowrap;
        }
        .mfa-factor-actions .ui-button {
          margin: 0;
        }
        .mfa-factor-actions .mfa-action-enable .ui-button-text,
        .mfa-factor-actions button.mfa-action-enable {
          color: #77ab13;
        }
        .mfa-factor-actions .mfa-action-danger .ui-button-text,
        .mfa-factor-actions button.mfa-action-danger {
          color: #ae432e;
        }
      </style>
      <table class="pagetable">
        <thead>
          <tr>
            <th>{lang('name')}</th>
            <th>{lang('type')}</th>
            <th>{lang('status')}</th>
            <th>{lang('options')}</th>
          </tr>
        </thead>
        <tbody>
        {foreach from=$mfa_factors item=f}
          <tr>
            <td>
              {$f.display_label|default:$f.label|escape}
              {if $f.factor_type == 'webauthn' && $f.meta_summary}
                <br /><small>{$f.meta_summary|escape}</small>
              {elseif $f.factor_type == 'webauthn' && $f.credential_suffix}
                <br /><small>{lang('mfa_cred_id_hint')}: {$f.credential_suffix|escape}</small>
              {/if}
            </td>
            <td>{$f.factor_type|escape}</td>
            <td>{if $f.enabled}{lang('enabled')}{else}{lang('disabled')}{/if}</td>
            <td class="mfa-factor-actions">
              <button type="submit" name="mfa_rename_factor" value="1" class="pagebutton mfa-action-edit"
                data-ui-icon="ui-icon-pencil"
                title="{lang('mfa_edit_label')}"
                onclick="var n=prompt('{lang('mfa_rename_prompt')|escape:'javascript'}','{$f.display_label|default:$f.label|escape:'javascript'}'); if(!n) return false; this.form.factor_id.value='{$f.id}'; this.form.factor_label.value=n;">
                {lang('mfa_edit_label')}
              </button>
              {if !$f.enabled && $f.can_enable}
              <button type="submit" name="mfa_enable_factor" value="1" class="pagebutton mfa-action-enable"
                data-ui-icon="ui-icon-check"
                title="{lang('enable')}"
                onclick="this.form.factor_id.value='{$f.id}';">
                {lang('enable')}
              </button>
              {/if}
              <button type="button" name="mfa_disable_factor" value="1" class="pagebutton mfa-action-danger"
                data-ui-icon="{if $f.enabled}ui-icon-cancel{else}ui-icon-trash{/if}"
                data-factor-id="{$f.id|escape}"
                data-mfa-confirm="{if $f.enabled}{lang('mfa_confirm_remove')|escape}{else}{lang('mfa_confirm_delete')|escape}{/if}"
                title="{if $f.enabled}{lang('disable')}{else}{lang('delete')}{/if}">
                {if $f.enabled}{lang('disable')}{else}{lang('delete')}{/if}
              </button>
            </td>
          </tr>
        {/foreach}
        </tbody>
      </table>
      <input type="hidden" name="factor_id" value="" />
      <input type="hidden" name="factor_label" value="" />
      <input type="hidden" name="confirm_remove" value="" />
      {/if}
    </div>

    <div class="pageoverflow">
      <h3>{lang('mfa_enroll_totp')}</h3>
      {if $mfa_enroll_secret == ''}
        <p>
          <input type="submit" class="pagebutton" name="mfa_start_totp" value="{lang('mfa_start_totp')}" />
        </p>
      {else}
        <p>{lang('mfa_scan_qr_or_secret')}</p>
        {if $mfa_qr_data_uri != ''}
        <p class="mfa-totp-qr">
          <img src="{$mfa_qr_data_uri|escape}" width="180" height="180" alt="{lang('mfa_qr_alt')}" />
        </p>
        {/if}
        <p>
          <label for="mfa_manual_secret">{lang('mfa_manual_secret')}</label><br />
          <code id="mfa_manual_secret">{$mfa_enroll_secret|escape}</code>
        </p>
        <p>
          <label for="totp_code">{lang('mfa_code_label')}</label>
          <input id="totp_code" name="totp_code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="10" />
          <input type="submit" class="pagebutton" name="mfa_confirm_totp" value="{lang('submit')}" />
          <input type="submit" class="pagebutton" name="mfa_cancel_enroll" value="{lang('cancel')}" />
        </p>
        <p class="warning">{lang('mfa_enroll_secret_warning')}</p>
      {/if}
    </div>
  </form>

  <div class="pageoverflow">
    <h3>{lang('mfa_enroll_passkey')}</h3>
    <p>{lang('mfa_passkey_help')}</p>
    <p>
      <button type="button" class="pagebutton" id="mfa-wa-register" data-ui-icon="ui-icon-key" data-attachment="platform">{lang('mfa_register_passkey')}</button>
      <button type="button" class="pagebutton" id="mfa-wa-register-security" data-ui-icon="ui-icon-locked" data-attachment="cross-platform">{lang('mfa_register_security_key')}</button>
    </p>
    <p><small>{lang('mfa_security_key_help')}</small></p>
    <p id="mfa-wa-setup-msg" class="pagemessage" hidden></p>
    <script src="{$mfa_js}"></script>
    <script>
    (function () {
      if (!window.CMSMS_MFA) return;
      function bind(btn) {
        if (!btn) return;
        btn.addEventListener('click', function () {
          CMSMS_MFA.registerPasskey(
            '{$mfa_wa_options_url|escape:'javascript'}',
            '{$mfa_form_url|escape:'javascript'}',
            '{$mfa_csrf_name|escape:'javascript'}',
            '{$mfa_csrf_value|escape:'javascript'}',
            function (msg) {
              var el = document.getElementById('mfa-wa-setup-msg');
              el.hidden = false;
              el.textContent = msg;
              if (msg && msg.indexOf('ok') === 0) {
                window.location = '{$mfa_form_url|escape:'javascript'}&active_tab=securitytab';
              }
            },
            { attachment: btn.getAttribute('data-attachment') || 'platform' }
          );
        });
      }
      bind(document.getElementById('mfa-wa-register'));
      bind(document.getElementById('mfa-wa-register-security'));
    })();
    </script>
  </div>
  {$tab_end}
{/if}

{if $managesettings}
{$advancedtab_start}
<form method="post" action="{$formurl}">
  <input type="hidden" name="active_tab" value="advtab" />
    <div class="pageoverflow">
      <div class="invisible">
      <input type="hidden" name="edituserprefs" value="true" />
      <input type="hidden" name="old_default_cms_lang" value="{$old_default_cms_lang}" />
      </div>
      <p class="pageinput">
        <input type="submit" name="submit_prefs" value="{'submit'|lang}" class="pagebutton" />
        <input type="submit" name="cancel" value="{'cancel'|lang}" class="pagebutton" />
      </p>
    </div>
    <fieldset>
      <legend>{'lang_settings_legend'|lang}:</legend>
      <div class="pageoverflow">
	<p class="pagetext"><label for="language">{'language'|lang}:</label>&nbsp;{cms_help key2='help_myaccount_language' title='language'|lang}</p>
	<p class="pageinput">
	  <select id="language" name="default_cms_language">
	    {html_options options=$language_opts selected=$default_cms_language}
	  </select>
	</p>
      </div>

      <div class="pageoverflow">
        <p class="pagetext"><label for="dateformat">{'date_format_string'|lang}:</label>&nbsp;{cms_help key2='help_myaccount_dateformat' title='date_format_string'|lang}</p>
	<p class="pageinput">
 	  <input class="pagenb" size="20" maxlength="255" type="text" name="date_format_string" value="{$date_format_string}" />
 	  {'date_format_string_help'|lang}
	</p>
      </div>
    </fieldset>

    <fieldset>
      <legend>{'content_editor_legend'|lang}:</legend>
      <div class="pageoverflow">
        <p class="pagetext"><label for="wysiwyg">{'wysiwygtouse'|lang}:</label>&nbsp;{cms_help key2='help_myaccount_wysiwyg' title='wysiwygtouse'|lang}</p>
        <p class="pageinput">
	  <select id="wysiwyg" name="wysiwyg">
	    {html_options options=$wysiwyg_opts selected=$wysiwyg}
	  </select>
	</p>
      </div>

      <div class="pageoverflow">
	<p class="pagetext"><label for="syntaxh">{'syntaxhighlightertouse'|lang}:</label>&nbsp;{cms_help key2='help_myaccount_syntax' title='syntaxhighlightertouse'|lang}</p>
	<p class="pageinput">
	  <select id="syntaxh" name="syntaxhighlighter">
	    {html_options options=$syntax_opts selected=$syntaxhighlighter}
	  </select>
	</p>
      </div>

      <div class="pageoverflow">
        <p class="pagetext"><label for="ce_navdisplay">{lang('ce_navdisplay')}:</label>&nbsp;{cms_help key2='help_myaccount_ce_navdisplay' title=lang('ce_navdisplay')}</p>
        <p class="pageinput">
          {$opts['']=lang('none')}
          {$opts['menutext']=lang('menutext')}
          {$opts['title']=lang('title')}
          <select id="ce_navdisplay" name="ce_navdisplay">
          {html_options options=$opts selected=$ce_navdisplay}
          </select>
        </p>
      </div>

      <div class="pageoverflow">
        <p class="pagetext"><label for="parent_id">{'defaultparentpage'|lang}:</label>&nbsp;{cms_help key2='help_myaccount_dfltparent' title='defaultparentpage'|lang}</p>
	<p class="pageinput">{$default_parent}</p>
      </div>

      <div class="pageoverflow">
	<p class="pagetext"><label for="indent">{'adminindent'|lang}:</label>&nbsp;{cms_help key2='help_myaccount_indent' title='adminindent'|lang}</p>
	<p class="pageinput">
	  <input class="pagenb" type="checkbox" id="indent" name="indent" {if $indent == true}checked="checked"{/if} />
	  {'indent'|lang}
	</p>
      </div>
      <!-- content display //-->
    </fieldset>

    <fieldset>
      <legend>{'admin_layout_legend'|lang}:</legend>
      <div class="pageoverflow">
	<p class="pagetext"><label for="admintheme">{'admintheme'|lang}:</label>&nbsp;{cms_help key2='help_myaccount_admintheme' title='admintheme'|lang}</p>
	<p class="pageinput">
	  <select id="admintheme" name="admintheme">
	    {html_options options=$themes_opts selected=$admintheme}
	  </select>
	</p>
      </div>

      <div class="pageoverflow">
        <p class="pagetext"><label for="homepage">{'homepage'|lang}:</label>&nbsp;{cms_help key2='help_myaccount_homepage' title='homepage'|lang}</p>
        <p class="pageinput">
	  {$homepage}
	</p>
      </div>

      <div class="pageoverflow">
	<p class="pagetext"><label for="admincallout">{'admincallout'|lang}:</label>&nbsp;{cms_help key2='help_myaccount_admincallout' title='admincallout'|lang}</p>
	<p class="pageinput">
	  <input class="pagenb" id="admincallout" type="checkbox" name="bookmarks" {if $bookmarks == true}checked="checked"{/if} />
	  {'showbookmarks'|lang}
	</p>
      </div>

      <div class="pageoverflow">
	<p class="pagetext"><label for="hidehelp">{'hide_help_links'|lang}:</label>&nbsp;{cms_help key2='help_myaccount_hidehelp' title='hide_help_links'|lang}</p>
	<p class="pageinput">
	  <input class="pagenb" id="hidehelp" type="checkbox" name="hide_help_links" {if $hide_help_links == true}checked="checked"{/if} />
	  {'hide_help_links_help'|lang}
	</p>
      </div>

   <div class="pageoverflow">
     <div class="invisible">
	<input type="hidden" name="edituserprefs" value="true" />
	<input type="hidden" name="old_default_cms_lang" value="{$old_default_cms_lang}" />
     </div>
     <p class="pageinput">
	<input type="submit" name="submit_prefs" value="{'submit'|lang}" class="pagebutton" />
	<input type="submit" name="cancel" value="{'cancel'|lang}" class="pagebutton" />
     </p>
   </div>
 </form>

{$tab_end}
{/if}

{$tabs_end}
</div>
