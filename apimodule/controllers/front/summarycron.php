<?php
/**
 * Cron entry point: pre-generates yesterday's summary for each enabled store and sends one push per store/day.
 * /index.php?fc=module&module=apimodule&controller=summarycron&cron_token=SECRET [&force=1] [&push=0]
 * Returns no store data. Secret lives in the module settings.
 */
require_once _PS_MODULE_DIR_ . 'apimodule/classes/ApimoduleSummary.php';

class ApimoduleSummarycronModuleFrontController extends ModuleFrontController
{
    public $ssl = true;
    public $display_column_left = false;
    public $header = false;

    public function initContent()
    {
        $secret = (string)Configuration::get('APIMODULE_SUMMARY_CRON_TOKEN');
        if ($secret === '' || !hash_equals($secret, ApimoduleSummary::param('cron_token'))) {
            ApimoduleSummary::fail(403, 'forbidden', 'Invalid cron token.');
        }
        if (!Configuration::get('APIMODULE_SUMMARY_STATUS')) {
            ApimoduleSummary::reply(200, array('version' => 2, 'status' => true, 'skipped' => 'feature_disabled'));
        }
        @set_time_limit(300); // one AI call per shop can take 25 s
        $m = new ApimoduleSummary();
        $force = ApimoduleSummary::param('force') === '1';
        $time = (string)Configuration::get('APIMODULE_SUMMARY_TIME');
        $now = new DateTime('now', $m->tz());
        if (!$force && preg_match('/^\d{2}:\d{2}$/', $time) && $now->format('H:i') < $time) {
            ApimoduleSummary::reply(200, array('version' => 2, 'status' => true, 'skipped' => 'too_early', 'summary_time' => $time));
        }
        $date = $m->yesterday();
        $lang = $m->defaultLang();
        $stores = array();
        foreach (preg_split('/\s*,\s*/', (string)Configuration::get('APIMODULE_SUMMARY_SHOPS'), -1, PREG_SPLIT_NO_EMPTY) as $s) {
            $n = $m->normalizeStore($s);
            if ($n !== false) {
                $stores[$n] = $n;
            }
        }
        if (!$stores) {
            $stores = array(0 => 0);
        }
        $results = array();
        foreach ($stores as $store_id) {
            $r = array('store_id' => $store_id, 'date' => $date, 'lang' => $lang);
            try {
                $pushed = $m->isPushed($store_id, $date, $lang);
                if (!$force && $pushed) {
                    $r['result'] = 'already_done';
                } else {
                    $data = $m->get($store_id, $date, $lang, $force);
                    $r['result'] = 'generated';
                    $r['source'] = $data['text']['source'];
                    // at most one push per store/date/lang, even with force=1; the claim is atomic, so overlapping cron hits cannot both push
                    if (!$pushed && ApimoduleSummary::param('push') !== '0' && $m->claimPush($store_id, $date, $lang)) {
                        $first = isset($data['text']['bullets'][0]) ? trim((string)$data['text']['bullets'][0]) : '';
                        $this->module->sendNotifications(array(
                            'action' => 'daily_summary',
                            'body' => $first !== '' ? $first : $date,
                            'data' => array('date' => $date, 'store_id' => $store_id, 'lang' => $lang, 'site_url' => $this->module->pushSiteUrl())
                        ));
                        $r['push'] = 'attempted';
                    }
                }
            } catch (Exception $e) {
                $r['result'] = 'error';
                PrestaShopLogger::addLog('apimodule summarycron: ' . get_class($e) . ': ' . $e->getMessage(), 3);
            } catch (Throwable $e) {
                $r['result'] = 'error';
                PrestaShopLogger::addLog('apimodule summarycron: ' . get_class($e) . ': ' . $e->getMessage(), 3);
            }
            $results[] = $r;
        }
        ApimoduleSummary::reply(200, array('version' => 2, 'status' => true, 'results' => $results));
    }
}
