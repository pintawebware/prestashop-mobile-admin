<?php
/**
 * 2.10.3: binds tokens issued before 2.6.0 to the employee's current password (see ApimoduleAuth::ensureSchema()).
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_2_10_3($module)
{
    require_once _PS_MODULE_DIR_ . 'apimodule/classes/ApimoduleAuth.php';

    Tools::clearSmartyCache();
    Configuration::deleteByName('APIMODULE_AUTH_SCHEMA'); // run the (idempotent) schema step again

    return ApimoduleAuth::ensureSchema();
}
