<?php
if (!isset($gCms)) {
    exit;
}
if (!$this->CheckPermission('Manage Member MFA') && !$this->CheckPermission('Modify Site Preferences')) {
    echo $this->ShowErrors($this->Lang('admindescription'));
    return;
}
echo '<p>' . htmlspecialchars($this->Lang('defaultadmin'), ENT_QUOTES, 'UTF-8') . '</p>';
if ($this->has_cmsmsext()) {
    echo '<p>CMSMSExt detected (optional UI helpers available).</p>';
}
