<?php
/**
 * Low stock list. Contract: docs/mobile-low-stock-api.md
 *
 * @api {post} /index.php?fc=module&module=apimodule&controller=lowstock  Low stock items
 * @apiParam {String} token      Mobile API token.
 * @apiParam {Number} [page]     1-based, default 1.
 * @apiParam {Number} [limit]    1..100, default 20.
 * @apiParam {String} [sort]     asc|desc by quantity, default asc.
 * @apiParam {Number} [store_id] 0 = every shop of the employee.
 */
require_once _PS_MODULE_DIR_ . 'apimodule/classes/ApimoduleSummary.php';
require_once _PS_MODULE_DIR_ . 'apimodule/classes/ApimoduleAuth.php';
require_once _PS_MODULE_DIR_ . 'apimodule/classes/ApimoduleLowStock.php';

class ApimoduleLowstockModuleFrontController extends ModuleFrontController
{
    public $ssl = true;
    public $display_column_left = false;
    public $header = false;

    public function initContent()
    {
        $employee = ApimoduleAuth::guard(ApimoduleAuth::TAB_PRODUCTS);
        if (!ApimoduleLowStock::enabled()) {
            ApimoduleSummary::fail(403, 'feature_disabled', 'Low stock is disabled in the module settings.');
        }
        $page = ApimoduleSummary::param('page');
        $page = $page === '' ? 1 : $page;
        if (!ctype_digit((string)$page) || strlen((string)$page) > 9 || (int)$page < 1) {
            ApimoduleSummary::fail(400, 'bad_page', 'page must be a positive integer of at most 9 digits.');
        }
        $limit = ApimoduleSummary::param('limit');
        $limit = $limit === '' ? 20 : $limit;
        if (!ctype_digit((string)$limit) || (int)$limit < 1) {
            ApimoduleSummary::fail(400, 'bad_limit', 'limit must be 1..100.');
        }
        $limit = min(100, (int)$limit);
        $sort = ApimoduleSummary::param('sort');
        $sort = $sort === '' ? 'asc' : $sort;
        if ($sort !== 'asc' && $sort !== 'desc') {
            ApimoduleSummary::fail(400, 'bad_sort', 'sort must be asc or desc.');
        }
        $store = ApimoduleSummary::param('store_id');
        $shops = ApimoduleAuth::shopIds($employee);
        if ($store !== '' && $store !== '0') {
            if (!ctype_digit($store) || strlen($store) > 9) {
                ApimoduleSummary::fail(400, 'bad_store_id', 'store_id must be a number.');
            }
            if (!in_array((int)$store, $shops, true)) {
                ApimoduleSummary::fail(403, 'bad_store', 'Unknown store_id.'); // a shop the employee does not manage looks like a missing one
            }
            $shops = array((int)$store);
        }
        $threshold = ApimoduleLowStock::threshold();
        $items = array();
        $total = 0;
        try {
            if (Configuration::get('PS_STOCK_MANAGEMENT')) {
                list($total, $rows) = ApimoduleLowStock::listItems($shops, $threshold, $sort, (int)$page, $limit);
                foreach ($rows as $r) {
                    $items[] = ApimoduleLowStock::describe($r['id_product'], $r['id_product_attribute'], $r['quantity'], $r['shop_id'], (int)$employee->id_lang, $threshold);
                }
            }
        } catch (Throwable $e) {
            PrestaShopLogger::addLog('apimodule lowstock: ' . get_class($e) . ': ' . $e->getMessage(), 3);
            ApimoduleSummary::fail(500, 'internal_error', 'Could not build the list.');
        }
        ApimoduleSummary::reply(200, array('version' => 2, 'status' => true, 'response' => array(
            'threshold' => $threshold, 'total' => $total, 'page' => (int)$page, 'limit' => $limit, 'items' => $items)));
    }
}
