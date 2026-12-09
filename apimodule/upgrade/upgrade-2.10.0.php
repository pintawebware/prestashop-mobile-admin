<?php
/**
 * 2.10.0: release package, no schema or settings change.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_2_10_0($module)
{
    Tools::clearSmartyCache();

    return true;
}
