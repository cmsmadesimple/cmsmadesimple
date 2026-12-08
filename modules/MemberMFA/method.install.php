<?php
if (!isset($gCms)) {
    exit;
}

$this->CreatePermission('Manage Member MFA', 'Manage Member MFA');
$this->SetPreference('enabled', '1');
$this->Audit(0, $this->Lang('friendlyname'), 'Installed');
