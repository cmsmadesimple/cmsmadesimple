<?php
if (!isset($gCms)) {
    exit;
}

$this->RemovePermission('Manage Member MFA');
$this->RemovePreference('enabled');
$this->Audit(0, $this->Lang('friendlyname'), 'Uninstalled');
