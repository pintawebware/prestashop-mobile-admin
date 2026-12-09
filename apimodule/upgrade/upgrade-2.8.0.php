<?php
/**
 * 2.8.0: low stock - flag table, default settings (off, threshold 3; existing values kept), actionUpdateQuantity hook.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_2_8_0($module)
{
    require_once _PS_MODULE_DIR_ . 'apimodule/classes/ApimoduleLowStock.php';

    Tools::clearSmartyCache();

    return ApimoduleLowStock::ensureTable() && ApimoduleLowStock::ensureSettings() && $module->registerHook('actionUpdateQuantity', Shop::getShops(false, null, true));
}
