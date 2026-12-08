<?php
if (!isset($gCms)) {
    exit;
}

use CMSMS\Mfa\MemberService;
use CMSMS\Mfa\RateLimit;
use CMSMS\Mfa\Recovery;
use CMSMS\Mfa\Schema;
use CMSMS\Mfa\Store;
use CMSMS\Mfa\Totp;

$uid = MemberService::pending_uid();
$error = '';
$ok_msg = '';

if ($uid < 1) {
    echo '<div class="membermfa error">' . htmlspecialchars($this->Lang('error_no_pending'), ENT_QUOTES, 'UTF-8') . '</div>';
    return;
}

Schema::ensure();
$realm = Schema::REALM_MEMBER;

if (isset($params['submit'])) {
    if (RateLimit::too_many($realm, $uid)) {
        $error = $this->Lang('error_rate');
    } else {
        RateLimit::hit($realm, $uid);
        $code = trim((string) ($params['mfa_code'] ?? ''));
        $verified = false;
        $secret = Store::get_totp_secret($realm, $uid);
        if ($secret && Totp::verify($secret, $code)) {
            $verified = true;
        } elseif (Recovery::verify_and_consume($realm, $uid, $code)) {
            $verified = true;
        }
        if ($verified) {
            MemberService::finalize_member_login($uid);
            $ok_msg = 'OK';
            echo '<div class="membermfa ok">Signed in.</div>';
            return;
        }
        $error = $this->Lang('error_verify');
    }
}

$smarty = $this->GetActionTemplateObject();
if (!$smarty) {
    $smarty = \CmsApp::get_instance()->GetSmarty();
}
$smarty->assign('error', $error);
$smarty->assign('formstart', $this->CreateFormStart($id, 'default', $returnid));
$smarty->assign('formend', $this->CreateFormEnd());
$smarty->assign('code_input', $this->CreateInputText($id, 'mfa_code', '', 12, 20));
$smarty->assign('submit', $this->CreateInputSubmit($id, 'submit', $this->Lang('submit')));
$smarty->assign('title', $this->Lang('challenge_title'));
$smarty->assign('help', $this->Lang('challenge_help'));
$smarty->assign('code_label', $this->Lang('code_label'));
echo $this->ProcessTemplate('challenge.tpl');
