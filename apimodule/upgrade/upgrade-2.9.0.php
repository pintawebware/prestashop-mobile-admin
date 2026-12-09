<?php
/**
 * 2.9.0: scan lookup (controller only, no schema or settings change).
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_2_9_0($module)
{
    Tools::clearSmartyCache();

    return true;
}
