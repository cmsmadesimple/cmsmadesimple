<?php
#--------------------------------------------------
# See DOCS/LICENSE for full license information.
#--------------------------------------------------
if (!defined('CMS_VERSION')) exit;
if( !$this->CheckPermission('Modify Modules') ) return;

// Preserve origin tab (Available Modules vs Upgrades Available) across confirm/submit/success.
$allowed_tabs = ['modules', 'newversions'];
$origin_tab = '';
if( !empty($params['__activetab']) ) {
    $origin_tab = trim(cleanValue($params['__activetab']));
}
elseif( !empty($params['active_tab']) ) {
    // Legacy param name used by some ModuleManager links.
    $origin_tab = trim(cleanValue($params['active_tab']));
}
if( !in_array($origin_tab, $allowed_tabs, TRUE) ) {
    $origin_tab = '';
}

$resolve_tab = function($is_upgrade) use ($origin_tab) {
    if( $origin_tab !== '' ) return $origin_tab;
    return $is_upgrade ? 'newversions' : 'modules';
};

$this->SetCurrentTab($origin_tab !== '' ? $origin_tab : 'modules');

if( isset($params['cancel']) ) {
    $this->SetMessage($this->Lang('msg_cancelled'));
    $this->RedirectToAdminTab($origin_tab !== '' ? $origin_tab : '');
}

$module_name = get_parameter_value($params,'name');
$module_version  = get_parameter_value($params,'version');
$module_filename  = get_parameter_value($params,'filename');
$module_size = get_parameter_value($params,'size');

// Phase 1: Download and expand XML packages
if( isset($params['submit']) && !empty($params['modlist']) ) {
    try {
        set_time_limit(9999);
        $modlist = json_decode(base64_decode($params['modlist']), TRUE);
        if( !is_array($modlist) || !count($modlist) ) throw new CmsInvalidDataException($this->Lang('error_missingparams'));

        foreach( $modlist as $key => $rec ) {
            if( $rec['action'] != 'i' && $rec['action'] != 'u' ) continue;
            if( !isset($rec['filename']) || !isset($rec['size']) ) throw new CmsInvalidDataException($this->Lang('error_missingparams'));
            modmgr_utils::get_module_xml($rec['filename'], $rec['size']);
        }

        $ops = cmsms()->GetModuleOperations();
        foreach( $modlist as $key => &$rec ) {
            if( $rec['action'] != 'i' && $rec['action'] != 'u' ) continue;
            $xml_filename = modmgr_utils::get_module_xml($rec['filename'], $rec['size'], $rec['md5sum'] ?? '');
            $rec['tmpfile'] = $xml_filename;
            $ops->ExpandXMLPackage($xml_filename, 1);
        }

        // Infer upgrade vs install from the primary (last) queued action when tab was not supplied.
        $last_key = array_key_last($modlist);
        $is_upgrade = (isset($modlist[$last_key]['action']) && $modlist[$last_key]['action'] === 'u');
        $tab = $resolve_tab($is_upgrade);
        $this->SetCurrentTab($tab);

        $key = 'modmgr_'.md5(__FILE__.time());
        $tmp_file = TMP_CACHE_LOCATION . '/' . $key . '.json';
        file_put_contents($tmp_file, json_encode($modlist));
        // Sidecar so phase 2 still knows the origin tab if request params are dropped mid-upgrade.
        file_put_contents($tmp_file . '.tab', $tab);
        $this->Redirect($id, 'installmodule', $returnid, ['doinstall' => $key, '__activetab' => $tab]);
    }
    catch( Exception $e ) {
        $this->SetError($e->GetMessage() ?: get_class($e));
        $this->RedirectToAdminTab($origin_tab !== '' ? $origin_tab : '');
    }
}

// Phase 2: Execute queued install/upgrade/activate actions
if( isset($params['doinstall']) ) {
    $doinstall_key = trim($params['doinstall']);
    $tab_file = TMP_CACHE_LOCATION . '/' . $doinstall_key . '.json.tab';
    $tab = $origin_tab;
    if( $tab === '' && is_file($tab_file) ) {
        $tab = trim(@file_get_contents($tab_file));
    }
    if( !in_array($tab, $allowed_tabs, TRUE) ) {
        $tab = '';
    }
    // Fall back by inspecting the queued actions if needed.
    if( $tab === '' ) {
        $json_file = TMP_CACHE_LOCATION . '/' . $doinstall_key . '.json';
        $modlist = is_file($json_file) ? json_decode(@file_get_contents($json_file), TRUE) : null;
        $is_upgrade = false;
        if( is_array($modlist) && count($modlist) ) {
            $last_key = array_key_last($modlist);
            $is_upgrade = (isset($modlist[$last_key]['action']) && $modlist[$last_key]['action'] === 'u');
        }
        $tab = $is_upgrade ? 'newversions' : 'modules';
    }
    @unlink($tab_file);

    try {
        modmgr_install_helper::execute_queued_actions($doinstall_key, $this);
        $this->SetMessage($this->Lang('success'));
    }
    catch( Exception $e ) {
        $this->SetError($e->GetMessage() ?: get_class($e));
    }
    $this->SetCurrentTab($tab);
    $this->RedirectToAdminTab($tab);
}

// Phase 3: Resolve dependencies and display confirmation
try {
    if( !isset($params['doinstall']) && $module_name == '' || $module_version == '' || $module_filename == '' || $module_size < 100 ) {
        throw new CmsInvalidDataException($this->Lang('error_missingparams'));
    }

    $uselatest = (int) $this->GetPreference('latestdepends', 1);
    $alldeps = modmgr_install_helper::resolve_dependencies($module_name, $module_version, $uselatest);

    // fetch and merge latest info for all dependencies
    $alldeps = modmgr_install_helper::merge_latest_dep_info($alldeps, $uselatest, $this);

    // add our current item
    $alldeps[$module_name] = array('name' => $module_name, 'version' => $module_version, 'filename' => $module_filename, 'size' => $module_size);

    // determine actions and validate
    $alldeps = modmgr_install_helper::assign_actions($alldeps);
    modmgr_install_helper::validate_deps($alldeps, $this);

    if( !count($alldeps) ) {
        $this->SetError($this->Lang('err_nothingtodo'));
        $this->RedirectToAdminTab($origin_tab !== '' ? $origin_tab : '');
    }

    // display confirmation template
    $last_key = array_key_last($alldeps);
    $is_upgrade = ($alldeps[$last_key]['action'] == 'u') ? 1 : 0;
    $tab = $resolve_tab((bool)$is_upgrade);
    $this->SetCurrentTab($tab);

    $tpl = $smarty->CreateTemplate($this->GetTemplateResource('installinfo.tpl'), null, null, $smarty);
    $parms = array(
        'name' => $module_name,
        'version' => $module_version,
        'filename' => $module_filename,
        'size' => $module_size,
        '__activetab' => $tab,
    );
    $tpl->assign('return_url', $this->create_url($id, 'defaultadmin', $returnid, array('__activetab' => $tab)));
    $tpl->assign('form_start', $this->CreateFormStart($id, 'installmodule', $returnid, 'post', '', FALSE, '', $parms).
                    $this->CreateInputHidden($id, 'modlist', base64_encode(json_encode($alldeps))));
    $tpl->assign('formend', $this->CreateFormEnd());
    $tpl->assign('module_name', $module_name);
    $tpl->assign('module_version', $module_version);
    $tpl->assign('is_upgrade', $is_upgrade);
    $tpl->assign('dependencies', $alldeps);
    $tpl->display();
}
catch( Exception $e ) {
    $this->SetError($e->GetMessage() ?: get_class($e));
    $this->RedirectToAdminTab($origin_tab !== '' ? $origin_tab : '');
}
#
# EOF
#
