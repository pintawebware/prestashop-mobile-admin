<?php
/**
 * 2.5.0: AI daily summary - cache table and default settings (cron secret generated once, existing values kept).
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_2_5_0($module)
{
    require_once _PS_MODULE_DIR_ . 'apimodule/classes/ApimoduleSummary.php';

    Tools::clearSmartyCache(); // compiled templates from the previous version must not survive the upgrade

    return ApimoduleSummary::ensureTable() && ApimoduleSummary::ensureSettings();
}
