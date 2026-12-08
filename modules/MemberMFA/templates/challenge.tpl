<div class="membermfa challenge">
  <h2>{$title|escape}</h2>
  <p>{$help|escape}</p>
  {if $error}<p class="error">{$error|escape}</p>{/if}
  {$formstart}
    <p><label>{$code_label|escape}</label> {$code_input}</p>
    <p>{$submit}</p>
  {$formend}
</div>
