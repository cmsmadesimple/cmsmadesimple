<?php
if (!isset($gCms)) {
    exit;
}

use CMSMS\Mfa\Recovery;
use CMSMS\Mfa\Schema;
use CMSMS\Mfa\Store;
use CMSMS\Mfa\Totp;

$uid = 0;
$feu = \cms_utils::get_module('FrontEndUsers');
if ($feu && method_exists($feu, 'LoggedInId')) {
    $uid = (int) $feu->LoggedInId();
}
if ($uid < 1) {
    $mams = \cms_utils::get_module('MAMS');
    if ($mams && method_exists($mams, 'LoggedInId')) {
        $uid = (int) $mams->LoggedInId();
    }
}
if ($uid < 1 && !empty($_SESSION['cms_mfa_member_loggedin_uid'])) {
    $uid = (int) $_SESSION['cms_mfa_member_loggedin_uid'];
}

if ($uid < 1) {
    echo '<div class="membermfa error">' . htmlspecialchars($this->Lang('not_logged_in'), ENT_QUOTES, 'UTF-8') . '</div>';
    return;
}

Schema::ensure();
$realm = Schema::REALM_MEMBER;
$error = '';
$message = '';
$recovery = null;
$secret = (string) ($_SESSION['cms_mfa_member_enroll'] ?? '');

if (isset($params['start_totp'])) {
    $_SESSION['cms_mfa_member_enroll'] = Totp::generate_secret();
    $secret = $_SESSION['cms_mfa_member_enroll'];
}

if (isset($params['confirm_totp'])) {
    $secret = (string) ($_SESSION['cms_mfa_member_enroll'] ?? '');
    $code = trim((string) ($params['totp_code'] ?? ''));
    if ($secret === '' || !Totp::verify($secret, $code)) {
        $error = $this->Lang('error_verify');
    } else {
        Store::save_totp($realm, $uid, $secret, 'Authenticator');
        $pack = Recovery::generate(8);
        Recovery::store($realm, $uid, $pack['hashes']);
        $recovery = $pack['plain'];
        unset($_SESSION['cms_mfa_member_enroll']);
        $secret = '';
        $message = $this->Lang('enabled_ok');
    }
}

$smarty = \CmsApp::get_instance()->GetSmarty();
$smarty->assign('error', $error);
$smarty->assign('message', $message);
$smarty->assign('recovery', $recovery);
$smarty->assign('secret', $secret);
$smarty->assign('formstart', $this->CreateFormStart($id, 'default', $returnid, 'post', '', false, '', ['action' => 'setup']));
$smarty->assign('formend', $this->CreateFormEnd());
$smarty->assign('start_btn', $this->CreateInputSubmit($id, 'start_totp', $this->Lang('start_totp')));
$smarty->assign('code_input', $this->CreateInputText($id, 'totp_code', '', 12, 20));
$smarty->assign('confirm_btn', $this->CreateInputSubmit($id, 'confirm_totp', $this->Lang('confirm_totp')));
$smarty->assign('title', $this->Lang('setup_title'));
$smarty->assign('help', $this->Lang('setup_help'));
$smarty->assign('secret_label', $this->Lang('secret_label'));
$smarty->assign('code_label', $this->Lang('code_label'));
echo $this->ProcessTemplate('setup.tpl');
