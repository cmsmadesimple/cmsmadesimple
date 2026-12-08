<script type="text/javascript">
jQuery(document).ready(function(){
  $('.helpicon').click(function(){
    var x = $(this).attr('name');
    $('#'+x).dialog();
  });

  /**
   * Keep the open My Account tab in the URL (active_tab=...) so refresh restores it.
   * Uses History.replaceState so CSRF (__c) and other query params stay intact.
   * Works for any #page_tabs children present (maintab, advancedtab, optional securitytab).
   */
  function cms_myaccount_persist_tab(tabId) {
    if (!tabId || !window.history || typeof window.history.replaceState !== 'function') {
      return;
    }
    try {
      var url = new URL(window.location.href);
      url.searchParams.set('active_tab', tabId);
      window.history.replaceState(null, document.title, url.pathname + url.search + url.hash);
    } catch (e) {
      // Ignore URL API / History failures; tab UI still works.
    }
  }

  // Delegated binding so tab clicks are captured even if headers render after this script.
  jQuery(document).on('mousedown', '#page_tabs > div', function () {
    cms_myaccount_persist_tab(this.id);
  });

  var initial = jQuery('#page_tabs > div.active').attr('id');
  if (initial) {
    cms_myaccount_persist_tab(initial);
  }
});
</script>

<div class="pagecontainer">
{$tab_start}

{if $manageaccount}
  {$maintab_start}
  <form method="post" action="{$formurl}&amp;active_tab=maintab">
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
{/if}

{if $managesettings}
{$advancedtab_start}
<form method="post" action="{$formurl}&amp;active_tab=advancedtab">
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
