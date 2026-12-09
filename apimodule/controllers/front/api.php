<?php
/**
 * Removed endpoint (module <= 2.4.4: login that minted tokens without valid credentials).
 * Kept as a stub ONLY so that uploading this archive over an old install overwrites the old file:
 * PrestaShop's module upload extracts over the existing folder and never deletes files.
 * The app logs in through controller=auth (action=login / action=pair).
 */
if (!defined('_PS_VERSION_')) {
    exit;
}
require_once _PS_MODULE_DIR_ . 'apimodule/classes/ApimoduleAuth.php';

class ApimoduleApiModuleFrontController extends ModuleFrontController
{
    public function initContent()
    {
        ApimoduleAuth::fail('gone', 'This endpoint was removed.');
    }
}
