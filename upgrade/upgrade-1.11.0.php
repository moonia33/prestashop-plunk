<?php

/**
 * 1.11.0 - disposable email domains are rejected in registration, checkout
 * and newsletter forms (FEAT_BLOCK_DISPOSABLE, on by default).
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_1_11_0(Plunkconnect $module): bool
{
    // Global value: the upgrade runs once for all shops, whatever the admin's shop context.
    Configuration::updateGlobalValue(PlunkConnect\Config::FEAT_BLOCK_DISPOSABLE, 1);
    $module->enableServicesYaml();

    return (bool) Configuration::updateValue(PlunkConnect\Config::DB_VERSION, '1.11.0');
}
