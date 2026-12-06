<?php

/**
 * 1.15.0 - registration form protection (FEAT_REGISTRATION_TURNSTILE, off by
 * default): Turnstile widget via `displayCustomerAccountForm`.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_1_15_0(Plunkconnect $module): bool
{
    PlunkConnect\Config::set(PlunkConnect\Config::FEAT_REGISTRATION_TURNSTILE, 0);
    if (!$module->registerHook('displayCustomerAccountForm')) {
        return false;
    }

    return (bool) Configuration::updateValue(PlunkConnect\Config::DB_VERSION, '1.15.0');
}
