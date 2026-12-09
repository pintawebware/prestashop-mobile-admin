<?php
/**
 * Scan lookup. Contract: docs/mobile-scan-api.md
 *
 * @api {post} /index.php?fc=module&module=apimodule&controller=scan  Find a product or an order by a scanned code
 * @apiParam {String} token  Mobile API token.
 * @apiParam {String} code   1..64 characters: letters, digits, space, . _ - / # : +
 * @apiParam {String} [type] auto|sku|ean|upc|isbn|order, default auto.
 */
require_once _PS_MODULE_DIR_ . 'apimodule/classes/ApimoduleSummary.php';
require_once _PS_MODULE_DIR_ . 'apimodule/classes/ApimoduleAuth.php';
require_once _PS_MODULE_DIR_ . 'apimodule/classes/ApimoduleLowStock.php';
require_once _PS_MODULE_DIR_ . 'apimodule/classes/ApimoduleScan.php';

class ApimoduleScanModuleFrontController extends ModuleFrontController
{
    public $ssl = true;
    public $display_column_left = false;
    public $header = false;

    public function initContent()
    {
        $employee = ApimoduleAuth::guard(); // token only; the rights are checked per kind of result below
        $code = ApimoduleSummary::param('code');
        $type = ApimoduleSummary::param('type');
        $type = $type === '' ? 'auto' : $type;
        if (!in_array($type, ApimoduleScan::TYPES, true)) {
            ApimoduleSummary::fail(400, 'bad_type', 'type must be auto, sku, ean, upc, isbn or order.');
        }
        if (!ApimoduleScan::validCode($code)) {
            ApimoduleSummary::fail(400, 'bad_code', 'code must be 1..64 characters: letters, digits, space and . _ - / # : +');
        }
        if (in_array($type, array('ean', 'upc', 'isbn'), true) && !ApimoduleScan::validFor($type, ApimoduleScan::barcode($code))) {
            ApimoduleSummary::fail(400, 'bad_code', 'code is not a valid ' . $type . '.');
        }
        if ($type === 'order' && !preg_match('/^(\d{1,8}|[A-Za-z0-9]{1,9})$/', ApimoduleScan::stripHash($code))) {
            ApimoduleSummary::fail(400, 'bad_code', 'order code must be an order number or reference.');
        }
        $canProducts = ApimoduleAuth::can($employee, ApimoduleAuth::TAB_PRODUCTS, 'view');
        $canOrders = ApimoduleAuth::can($employee, ApimoduleAuth::TAB_ORDERS, 'view');
        if (($type === 'order' && !$canOrders) || (in_array($type, array('sku', 'ean', 'upc', 'isbn'), true) && !$canProducts) || (!$canProducts && !$canOrders)) {
            ApimoduleSummary::fail(403, 'forbidden', 'Your employee profile has no permission for this action.');
        }
        try {
            $items = ApimoduleScan::lookup(ApimoduleAuth::shopIds($employee), $code, $type, $canProducts, $canOrders, (int)$employee->id_lang);
        } catch (Throwable $e) {
            PrestaShopLogger::addLog('apimodule scan: ' . get_class($e) . ': ' . $e->getMessage(), 3);
            ApimoduleSummary::fail(500, 'internal_error', 'Could not search.');
        }
        if (!$items) {
            ApimoduleSummary::fail(404, 'not_found', 'Nothing matched.');
        }
        ApimoduleSummary::reply(200, array('version' => 2, 'status' => true, 'response' => array(
            'code' => $code, 'type' => $type, 'count' => count($items), 'items' => $items)));
    }
}
