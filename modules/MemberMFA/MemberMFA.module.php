<?php
#CMS - CMS Made Simple
#(c) 2026 by the CMS Made Simple Development Team / contributors
#Visit our homepage at: https://www.cmsmadesimple.org
#
#This program is free software; you can redistribute it and/or modify
#it under the terms of the GNU General Public License as published by
#the Free Software Foundation; either version 2 of the License, or
#(at your option) any later version.

/**
 * Thin front-end adapter for core CMSMS MFA (member realm).
 * Prefers CMSMSExt helpers when present; never requires CGExtensions.
 */
class MemberMFA extends CMSModule
{
    public function GetName() { return 'MemberMFA'; }
    public function GetFriendlyName() { return $this->Lang('friendlyname'); }
    public function GetVersion() { return '1.0.0'; }
    public function MinimumCMSVersion() { return '2.2.24'; }
    public function GetHelp() { return $this->Lang('help'); }
    public function GetAuthor() { return 'master3395'; }
    public function GetAuthorEmail() { return 'master3395@users.noreply.github.com'; }
    public function GetChangeLog() { return $this->Lang('changelog'); }
    public function IsPluginModule() { return true; }
    public function HasAdmin() { return true; }
    public function GetAdminSection() { return 'usersgroups'; }
    public function GetAdminDescription() { return $this->Lang('admindescription'); }
    public function VisibleToAdminUser()
    {
        return $this->CheckPermission('Manage Groups') || $this->CheckPermission('Modify Site Preferences');
    }
    public function LazyLoadFrontend() { return false; }
    public function LazyLoadAdmin() { return true; }

    public function __construct()
    {
        parent::__construct();
        $this->register_hooks();
    }

    public function InitializeFrontend()
    {
        $this->RegisterModulePlugin();
        $this->RestrictUnknownParams();
        $this->SetParameterType('action', CLEAN_STRING);
        $this->SetParameterType('mfa_code', CLEAN_STRING);
        $this->SetParameterType('submit', CLEAN_STRING);
        $this->SetParameterType('totp_code', CLEAN_STRING);
        $this->SetParameterType('start_totp', CLEAN_STRING);
        $this->SetParameterType('confirm_totp', CLEAN_STRING);
    }

    public function InitializeAdmin()
    {
        $this->CreatePermission('Manage Member MFA', 'Manage Member MFA');
    }

    public function GetDependencies()
    {
        // Soft dependency only: CMSMSExt preferred when present for UI helpers.
        return [];
    }

    public function InstallPostMessage() { return $this->Lang('postinstall'); }
    public function UninstallPostMessage() { return $this->Lang('postuninstall'); }

    /**
     * Soft CMSMSExt detection for future shared tab helpers.
     */
    public function has_cmsmsext(): bool
    {
        return (bool) \cms_utils::get_module('CMSMSExt');
    }

    public function register_hooks(): void
    {
        \CMSMS\HookManager::add_hook(
            'FrontEndUsers::AfterLoginAuth',
            [$this, 'on_feu_after_login'],
            \CMSMS\HookManager::PRIORITY_HIGH
        );
        \CMSMS\HookManager::add_hook(
            'MAMS::AfterLoginAuth',
            [$this, 'on_mams_after_login'],
            \CMSMS\HookManager::PRIORITY_HIGH
        );
        // Some MAMS builds only fire BeforeLogin / OnLogin variants.
        \CMSMS\HookManager::add_hook(
            'MAMS::BeforeLogin',
            [$this, 'on_mams_noop'],
            \CMSMS\HookManager::PRIORITY_LOW
        );
    }

    public function on_feu_after_login($params)
    {
        if (!is_array($params)) {
            $params = [];
        }
        \CMSMS\Mfa\MemberService::on_after_login_auth($params);
        return $params;
    }

    public function on_mams_after_login($params)
    {
        if (!is_array($params)) {
            $params = [];
        }
        \CMSMS\Mfa\MemberService::on_after_login_auth($params);
        return $params;
    }

    public function on_mams_noop($params)
    {
        return $params;
    }
}
