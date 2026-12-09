<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_2_6_0($module)
{
    require_once _PS_MODULE_DIR_ . 'apimodule/classes/ApimoduleAuth.php';

    Tools::clearSmartyCache();
    Configuration::deleteByName('APIMODULE_AUTH_SCHEMA'); // run the (idempotent) schema step again

    return ApimoduleAuth::ensureSchema();
}
