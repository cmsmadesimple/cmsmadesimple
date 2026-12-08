{* My Account → Security tab (admin MFA settings). Do not print secrets in screenshots/PRs.
   Kept in sync with the Security section of myaccount.tpl (live display uses myaccount.tpl). *}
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

  $(document).on('click', '#mfa-security-form button.mfa-action-regenerate', function(ev){
    ev.preventDefault();
    ev.stopPropagation();
    var $btn = $(this);
    var form = document.getElementById('mfa-security-form');
    if (!form) {
      return false;
    }
    var msg = $btn.attr('data-mfa-confirm') || '';
    cms_confirm(
      msg,
      '{lang('confirm')|escape:'javascript'}',
      '{lang('confirm')|escape:'javascript'}',
      '{lang('cancel')|escape:'javascript'}'
    ).done(function(){
      form.confirm_regenerate_recovery.value = '1';
      $(form).find('input[name="mfa_regenerate_recovery"]').remove();
      $('<input type="hidden" name="mfa_regenerate_recovery" value="1" />').appendTo(form);
      form.submit();
    });
    return false;
  });

  // Delegated: theme setUIButtons replaces data-ui-icon buttons after inline scripts run.
  function mfaRecoveryShowMsg(text, isError) {
    var msgEl = document.getElementById('mfa-recovery-msg');
    if (!msgEl) {
      return;
    }
    msgEl.hidden = false;
    msgEl.textContent = text;
    msgEl.className = isError ? 'pageerrorcontainer' : 'pagemessage';
  }
  function mfaRecoveryCodesOnly() {
    var codes = [];
    var nodes = document.querySelectorAll('#mfa-recovery-codes-list code');
    for (var i = 0; i < nodes.length; i++) {
      codes.push((nodes[i].textContent || '').replace(/\s+/g, ''));
    }
    return codes.join('\n');
  }
  function mfaRecoveryDownloadText() {
    var body = document.getElementById('mfa-recovery-download-body');
    if (body && body.value) {
      return body.value;
    }
    return mfaRecoveryCodesOnly();
  }
  function mfaRecoveryCopyFallback(text) {
    var ta = document.createElement('textarea');
    ta.value = text;
    ta.setAttribute('readonly', 'readonly');
    ta.style.position = 'fixed';
    ta.style.left = '-9999px';
    document.body.appendChild(ta);
    ta.select();
    var ok = false;
    try {
      ok = document.execCommand('copy');
    } catch (e) {
      ok = false;
    }
    document.body.removeChild(ta);
    return ok;
  }
  $(document).on('click', '#mfa-recovery-copy', function(ev){
    ev.preventDefault();
    var text = mfaRecoveryCodesOnly();
    if (!text) {
      mfaRecoveryShowMsg('{lang('mfa_recovery_copy_failed')|escape:'javascript'}', true);
      return false;
    }
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(function () {
        mfaRecoveryShowMsg('{lang('mfa_recovery_copied')|escape:'javascript'}', false);
      }).catch(function () {
        if (mfaRecoveryCopyFallback(text)) {
          mfaRecoveryShowMsg('{lang('mfa_recovery_copied')|escape:'javascript'}', false);
        } else {
          mfaRecoveryShowMsg('{lang('mfa_recovery_copy_failed')|escape:'javascript'}', true);
        }
      });
      return false;
    }
    if (mfaRecoveryCopyFallback(text)) {
      mfaRecoveryShowMsg('{lang('mfa_recovery_copied')|escape:'javascript'}', false);
    } else {
      mfaRecoveryShowMsg('{lang('mfa_recovery_copy_failed')|escape:'javascript'}', true);
    }
    return false;
  });
  $(document).on('click', '#mfa-recovery-download', function(ev){
    ev.preventDefault();
    var panel = document.getElementById('mfa-recovery-panel');
    var text = mfaRecoveryDownloadText();
    var filename = (panel && panel.getAttribute('data-download-filename')) || 'mfa-recovery-codes.txt';
    if (!text) {
      mfaRecoveryShowMsg('{lang('mfa_recovery_copy_failed')|escape:'javascript'}', true);
      return false;
    }
    try {
      var blob = new Blob([text], { type: 'text/plain;charset=utf-8' });
      var url = URL.createObjectURL(blob);
      var a = document.createElement('a');
      a.href = url;
      a.download = filename;
      a.style.display = 'none';
      document.body.appendChild(a);
      a.click();
      document.body.removeChild(a);
      setTimeout(function () { URL.revokeObjectURL(url); }, 1000);
      mfaRecoveryShowMsg('{lang('mfa_recovery_downloaded')|escape:'javascript'}', false);
    } catch (e) {
      mfaRecoveryShowMsg('{lang('mfa_recovery_copy_failed')|escape:'javascript'}', true);
    }
    return false;
  });

  // Delegated: setUIButtons replaces #mfa-wa-register and drops direct addEventListener handlers.
  function mfaWaSetupMsg(text, isError) {
    var el = document.getElementById('mfa-wa-setup-msg');
    if (!el) {
      return;
    }
    el.hidden = false;
    el.textContent = text || '';
    el.className = isError ? 'pageerrorcontainer' : 'pagemessage';
  }
  $(document).on('click', '#mfa-wa-register', function(ev){
    ev.preventDefault();
    ev.stopPropagation();
    if (!window.CMSMS_MFA || typeof CMSMS_MFA.registerPasskey !== 'function') {
      mfaWaSetupMsg('{lang('mfa_passkey_unavailable')|escape:'javascript'}', true);
      return false;
    }
    mfaWaSetupMsg('', false);
    var panel = document.getElementById('mfa-wa-enroll');
    var optionsUrl = (panel && panel.getAttribute('data-options-url')) || '{$mfa_wa_options_url|escape:'javascript'}';
    var postUrl = (panel && panel.getAttribute('data-post-url')) || '{$mfa_form_url|escape:'javascript'}';
    var csrfName = (panel && panel.getAttribute('data-csrf-name')) || '{$mfa_csrf_name|escape:'javascript'}';
    var csrfValue = (panel && panel.getAttribute('data-csrf-value')) || '{$mfa_csrf_value|escape:'javascript'}';
    CMSMS_MFA.registerPasskey(
      optionsUrl,
      postUrl,
      csrfName,
      csrfValue,
      function (msg) {
        if (msg && msg.indexOf('ok') === 0) {
          window.location = postUrl + (postUrl.indexOf('?') >= 0 ? '&' : '?') + 'active_tab=securitytab';
          return;
        }
        mfaWaSetupMsg(msg || '{lang('mfa_passkey_register_failed')|escape:'javascript'}', true);
      },
      { attachment: 'any' }
    );
    return false;
  });
});
</script>
<form method="post" action="{$mfa_form_url}" id="mfa-security-form">
  <input type="hidden" name="active_tab" value="securitytab" />
  <input type="hidden" name="{$mfa_csrf_name}" value="{$mfa_csrf_value}" />

  <div class="pageoverflow">
    <p>{$mfa_setup_help|default:''}{if !$mfa_setup_help}{lang('mfa_setup_help')}{/if}</p>
  </div>

  {if $mfa_admin_discord_available}
  <div class="pageoverflow">
    <h3>{lang('mfa_admin_discord_title')}</h3>
    <p>{lang('mfa_admin_discord_help')}</p>
    <p class="pageinput">
      <label>
        <input type="checkbox" name="mfa_admin_discord_enabled" value="1"{if $mfa_admin_discord_enabled} checked="checked"{/if} />
        {lang('mfa_admin_discord_enable')}
      </label>
    </p>
    <p class="pageinput">
      <input type="submit" class="pagebutton" name="mfa_save_discord_admin" value="{lang('submit')}" />
    </p>
  </div>
  {/if}

  {if $mfa_recovery_codes || $mfa_can_manage_recovery}
  <div class="pageoverflow" id="mfa-recovery-panel"
    data-sitename="{$mfa_sitename|escape}"
    data-date-label="{$mfa_recovery_date_label|escape}"
    data-download-filename="{$mfa_recovery_download_filename|escape}">
    <h3>{lang('mfa_recovery_title')}</h3>
    {if $mfa_recovery_codes}
    <p class="warning">{lang('mfa_recovery_warning')}</p>
    <p><small>{$mfa_sitename|escape} &middot; {$mfa_recovery_date_label|escape}</small></p>
    <ul id="mfa-recovery-codes-list">
    {foreach from=$mfa_recovery_codes item=code}
      <li><code>{$code|escape}</code></li>
    {/foreach}
    </ul>
    <textarea id="mfa-recovery-download-body" hidden readonly>{$mfa_recovery_download_body|escape}</textarea>
    <style type="text/css">
      .mfa-recovery-actions {
        display: flex;
        flex-wrap: wrap;
        gap: 0.35rem 0.5rem;
        align-items: center;
        margin-top: 0.5rem;
      }
      .mfa-recovery-actions .ui-button {
        margin: 0;
      }
    </style>
    <p class="mfa-recovery-actions">
      <button type="button" class="pagebutton" id="mfa-recovery-copy" data-ui-icon="ui-icon-clipboard">{lang('mfa_recovery_copy')}</button>
      <button type="button" class="pagebutton" id="mfa-recovery-download" data-ui-icon="ui-icon-disk">{lang('mfa_recovery_download')}</button>
    </p>
    <p id="mfa-recovery-msg" class="pagemessage" hidden></p>
    {elseif $mfa_recovery_unused > 0}
    <p>{$mfa_recovery_unused_label|escape}</p>
    <p class="information">{lang('mfa_recovery_stored')}</p>
    {else}
    <p class="information">{lang('mfa_recovery_stored')}</p>
    {/if}
    <p class="mfa-recovery-actions">
      <button type="button" name="mfa_regenerate_recovery" value="1" class="pagebutton mfa-action-regenerate"
        data-ui-icon="ui-icon-refresh"
        data-mfa-confirm="{lang('mfa_confirm_regenerate_recovery')|escape}"
        title="{lang('mfa_recovery_regenerate')}">
        {lang('mfa_recovery_regenerate')}
      </button>
    </p>
    <input type="hidden" name="confirm_regenerate_recovery" value="" />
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
          <td>{$f.label|escape}</td>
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

<div class="pageoverflow" id="mfa-wa-enroll"
  data-options-url="{$mfa_wa_options_url|escape}&amp;attachment=any"
  data-post-url="{$mfa_form_url|escape}"
  data-csrf-name="{$mfa_csrf_name|escape}"
  data-csrf-value="{$mfa_csrf_value|escape}">
  <h3>{lang('mfa_enroll_passkey')}</h3>
  <p>{lang('mfa_passkey_help')}</p>
  <p>
    <button type="button" class="pagebutton" id="mfa-wa-register" data-ui-icon="ui-icon-key">{lang('mfa_register_passkey')}</button>
  </p>
  <p><small>{lang('mfa_security_key_help')}</small></p>
  <p id="mfa-wa-setup-msg" class="pagemessage" hidden></p>
  <script src="{$mfa_js}"></script>
</div>
