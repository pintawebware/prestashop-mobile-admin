<?php
/**
 * Formerly exposed delete_device / delete_user_devices without any authentication (anyone could make the module delete
 * devices at the push service). Device removal now lives in the module's back-office page (apimodule.php, CSRF + employee session).
 */
if (!defined('_PS_VERSION_')) {
    exit;
}
require_once _PS_MODULE_DIR_ . 'apimodule/classes/ApimoduleAuth.php';

class ApimoduleMainModuleFrontController extends ModuleFrontController
{
    public function initContent()
    {
        ApimoduleAuth::fail('gone', 'This endpoint was removed.');
    }
}
