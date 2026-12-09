<?php
/**
 * AI daily summary endpoint. Contract: docs/ai-daily-summary-api.md
 *
 * @api {post} /index.php?fc=module&module=apimodule&controller=dailysummary  AI daily summary
 * @apiParam {String} token      Mobile API token (login).
 * @apiParam {String} [date]     YYYY-MM-DD in the store time zone, default yesterday.
 * @apiParam {String} [lang]     uk|ru|en, default = module setting.
 * @apiParam {Number} [store_id] 0 = default shop.
 * @apiParam {Number} [refresh]  1 = bypass the cache (ignored if the cached row is younger than 60 s).
 */
require_once _PS_MODULE_DIR_ . 'apimodule/classes/ApimoduleSummary.php';
require_once _PS_MODULE_DIR_ . 'apimodule/classes/ApimoduleAuth.php';

class ApimoduleDailysummaryModuleFrontController extends ModuleFrontController
{
    public $ssl = true;
    public $display_column_left = false;
    public $header = false;

    public function initContent()
    {
        $employee = ApimoduleAuth::guard(ApimoduleAuth::TAB_STATS); // token + back-office "view" right for Stats
        if (!Configuration::get('APIMODULE_SUMMARY_STATUS')) {
            ApimoduleSummary::fail(403, 'feature_disabled', 'AI daily summary is disabled in the module settings.');
        }
        $m = new ApimoduleSummary();
        $store_id = $m->normalizeStore(ApimoduleSummary::param('store_id'));
        if ($store_id === false) {
            ApimoduleSummary::fail(400, 'bad_store', 'Unknown store_id.');
        }
        if (!in_array($store_id ? (int)$store_id : (int)Configuration::get('PS_SHOP_DEFAULT'), ApimoduleAuth::shopIds($employee), true)) {
            ApimoduleSummary::fail(403, 'bad_store', 'Unknown store_id.'); // a shop this employee does not manage looks like a missing one
        }
        $date = ApimoduleSummary::param('date') === '' ? $m->yesterday() : ApimoduleSummary::param('date');
        if (!$m->validDate($date)) {
            ApimoduleSummary::fail(400, 'bad_date', 'date must be YYYY-MM-DD and not in the future.');
        }
        $lang = ApimoduleSummary::param('lang') === '' ? $m->defaultLang() : $m->normalizeLang(ApimoduleSummary::param('lang'));
        if (!$lang) {
            ApimoduleSummary::fail(400, 'bad_lang', 'lang must be uk, ru or en.');
        }
        try {
            $data = $m->get($store_id, $date, $lang, ApimoduleSummary::param('refresh') === '1');
        } catch (Exception $e) {
            PrestaShopLogger::addLog('apimodule dailysummary: ' . get_class($e) . ': ' . $e->getMessage(), 3);
            ApimoduleSummary::fail(500, 'internal_error', 'Could not build the summary.');
        } catch (Throwable $e) {
            PrestaShopLogger::addLog('apimodule dailysummary: ' . get_class($e) . ': ' . $e->getMessage(), 3);
            ApimoduleSummary::fail(500, 'internal_error', 'Could not build the summary.');
        }
        ApimoduleSummary::reply(200, array('version' => 2, 'status' => true, 'response' => $data));
    }
}
