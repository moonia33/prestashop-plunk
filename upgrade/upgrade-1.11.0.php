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
    PlunkConnect\Config::set(PlunkConnect\Config::FEAT_BLOCK_DISPOSABLE, 1);
    $module->enableServicesYaml();

    return (bool) Configuration::updateValue(PlunkConnect\Config::DB_VERSION, '1.11.0');
}
