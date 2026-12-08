{* My Account → Security tab (admin MFA settings). Do not print secrets in screenshots/PRs. *}
<script type="text/javascript">
jQuery(document).ready(function(){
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
<form method="post" action="{$mfa_form_url}" id="mfa-security-form">
  <input type="hidden" name="active_tab" value="securitytab" />
  <input type="hidden" name="{$mfa_csrf_name}" value="{$mfa_csrf_value}" />

  <div class="pageoverflow">
    <p>{$mfa_setup_help|default:''}{if !$mfa_setup_help}{lang('mfa_setup_help')}{/if}</p>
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

<div class="pageoverflow">
  <h3>{lang('mfa_enroll_passkey')}</h3>
  <p>{lang('mfa_passkey_help')}</p>
  <p>
    <button type="button" class="pagebutton" id="mfa-wa-register" data-ui-icon="ui-icon-key">{lang('mfa_register_passkey')}</button>
  </p>
  <p id="mfa-wa-setup-msg" class="pagemessage" hidden></p>
  <script src="{$mfa_js}"></script>
  <script>
  (function () {
    var btn = document.getElementById('mfa-wa-register');
    if (!btn || !window.CMSMS_MFA) return;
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
        }
      );
    });
  })();
  </script>
</div>
