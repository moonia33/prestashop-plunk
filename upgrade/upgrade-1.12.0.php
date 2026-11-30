<?php

/**
 * 1.12.0 - blocked address patterns (`mail#@protonmail.com` bot sign-ups),
 * defaults added unless the shop already has patterns.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_1_12_0(Plunkconnect $module): bool
{
    // Global value, so every shop of a multistore install gets the defaults.
    if ('' === trim((string) Configuration::getGlobalValue(PlunkConnect\Config::BLOCKED_EMAIL_PATTERNS))) {
        Configuration::updateGlobalValue(PlunkConnect\Config::BLOCKED_EMAIL_PATTERNS, implode(',', PlunkConnect\Service\EmailDomainGuardService::DEFAULT_PATTERNS));
    }

    return (bool) Configuration::updateValue(PlunkConnect\Config::DB_VERSION, '1.12.0');
}
