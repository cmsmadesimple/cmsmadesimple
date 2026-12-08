<div class="membermfa setup">
  <h2>{$title|escape}</h2>
  <p>{$help|escape}</p>
  {if $error}<p class="error">{$error|escape}</p>{/if}
  {if $message}<p class="ok">{$message|escape}</p>{/if}
  {if $recovery}
    <ul>
    {foreach from=$recovery item=code}
      <li><code>{$code|escape}</code></li>
    {/foreach}
    </ul>
  {/if}
  {$formstart}
  {if $secret == ''}
    <p>{$start_btn}</p>
  {else}
    <p><label>{$secret_label|escape}</label> <code>{$secret|escape}</code></p>
    <p><label>{$code_label|escape}</label> {$code_input}</p>
    <p>{$confirm_btn}</p>
  {/if}
  {$formend}
</div>
