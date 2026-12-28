<?php
/**
 * 2007-2016 PrestaShop
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Academic Free License (AFL 3.0)
 * that is bundled with this package in the file LICENSE.txt.
 * It is also available through the world-wide-web at this URL:
 * http://opensource.org/licenses/afl-3.0.php
 * If you did not receive a copy of the license and are unable to
 * obtain it through the world-wide-web, please send an email
 * to license@prestashop.com so we can send you a copy immediately.
 *
 * DISCLAIMER
 *
 * Do not edit or add to this file if you wish to upgrade PrestaShop to newer
 * versions in the future. If you wish to customize PrestaShop for your
 * needs please refer to http://www.prestashop.com for more information.
 *
 *  @author PrestaShop SA <contact@prestashop.com>
 *  @copyright  2007-2016 PrestaShop SA
 *  @license    http://opensource.org/licenses/afl-3.0.php  Academic Free License (AFL 3.0)
 *  International Registered Trademark & Property of PrestaShop SA
 */

if (!defined('_PS_VERSION_')) {
    exit;
}
/**
 * @since   1.0
 */

//include_once(_PS_MODULE_DIR_.'apimodule/api.php');
require_once dirname(__FILE__) . '/classes/ApimoduleSummary.php';
require_once dirname(__FILE__) . '/classes/ApimoduleAuth.php';
require_once dirname(__FILE__) . '/classes/ApimoduleLowStock.php';

class Apimodule extends Module
{
    public function __construct()
    {
        $this->name = 'apimodule';
        $this->tab = 'administration';
        $this->module_key = 'b28a66c192e27c3e6fe37a6e9f0ff369';
        $this->version = '2.10.3';
        $this->author = 'Pinta Webware';
        $this->need_instance = 1;
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->l('Api Module');
        $this->description = $this->l('Api module for manager shop');
//        $this->ps_versions_compliancy = array('min' => '1.0', 'max' => '1.8.99.99');
    }




    /**
     * Load the configuration form
     */
    public function getContent()
    {
        if (Tools::isSubmit('apimoduleDeleteDevice')) {
            $this->ajaxDeleteDevice();
        }
        $this->context->controller->addCSS($this->_path . 'views/css/back.css');
        $this->context->controller->addJS($this->_path . 'views/js/back.js');
        $this->context->controller->addJS($this->_path . 'views/js/qrcode.js');
        $this->context->controller->addJS($this->_path . 'views/js/pairing.js');

        $site_info = $this->getSiteInfo();
        $devices = $site_info['devices'] ?? [];
        $site_id = $site_info['site_id'] ?? '';
        $get_push_limit = $this->getPushLimit($site_id);
        $is_limit_exeded = isset($get_push_limit['isLimitExeded']) ? $get_push_limit['isLimitExeded'] : false;
        if ($is_limit_exeded) {
            $error_warning = $this->l('The monthly limit for sending push notifications has been exceeded. To continue sending, purchase the premium version of the mobile application.');
        } else {
            $error_warning = false;    
        }
        $path = _MODULE_DIR_;
        $this->context->smarty->assign('pathModule', $path);
        $this->context->smarty->assign('devices', $devices);
        $this->context->smarty->assign('site_id', $site_id);
        $this->context->smarty->assign('device_csrf', Tools::hash('apimodule_delete_device'));
        $this->context->smarty->assign('error_warning', $error_warning);

        $output = $this->context->smarty->fetch($this->local_path.'views/templates/admin/configure.tpl');

        return $this->renderPairing() . $this->renderSummarySettings() . $output;
    }

    /** Back-office only (module configuration page: employee session + CSRF); the site id and the device must be our own. */
    private function ajaxDeleteDevice()
    {
        $ok = false;
        $csrf = Tools::getValue('csrf');
        $device = Tools::getValue('device_id');
        if (is_string($csrf) && hash_equals(Tools::hash('apimodule_delete_device'), $csrf) && is_string($device) && preg_match('/^[\w-]{1,64}$/', $device)) {
            $info = $this->getSiteInfo();
            foreach ((array)(isset($info['devices']) ? $info['devices'] : array()) as $d) {
                if (isset($d['device_id']) && (string)$d['device_id'] === $device && !empty($info['site_id'])) {
                    $ok = $this->deleteDevice($device, $info['site_id']);
                }
            }
        }
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        header('Content-Type: application/json');
        die(json_encode(array('success' => (bool)$ok)));
    }

    // ---- mobile pairing (QR) ------------------------------------------------

    const PAIRING_FORM_TOKEN = 'apimodule_pairing';

    /** Handles create / revoke POSTs (form CSRF = Tools::hash of a static string) and renders the panel. */
    private function renderPairing()
    {
        $employee = $this->context->employee;
        $messages = array();
        $payload = '';
        $code = '';
        $csrf = Tools::hash(self::PAIRING_FORM_TOKEN);
        $submitted = Tools::isSubmit('submitApimoduleCreatePairing') || Tools::isSubmit('submitApimoduleRevokeConnection');
        if ($submitted) {
            $given = Tools::getValue('pairing_csrf');
            if (!is_string($given) || !hash_equals($csrf, $given)) {
                $messages[] = array('type' => 'danger', 'text' => $this->l('Invalid security token. Reload the page and try again.'));
            } elseif (Tools::isSubmit('submitApimoduleCreatePairing')) {
                $name = Tools::getValue('pairing_device_name');
                $name = Tools::substr(trim(preg_replace('/[\x00-\x1f\x7f]+/', ' ', is_string($name) ? $name : '')), 0, 100);
                $code = ApimoduleAuth::createPairing($employee, $name);
                if ($code === false) {
                    $messages[] = array('type' => 'danger', 'text' => $this->l('This employee cannot be connected (inactive or manages no shop).'));
                } else {
                    $payload = json_encode(array('v' => 1, 'u' => $this->getBaseUrl(), 'c' => $code, 'm' => $this->version), JSON_UNESCAPED_SLASHES);
                }
            } else {
                $ok = ApimoduleAuth::revokeConnection($employee, (int)Tools::getValue('connection_id'));
                $messages[] = $ok ? array('type' => 'success', 'text' => $this->l('Device revoked.')) : array('type' => 'danger', 'text' => $this->l('Connection not found.'));
            }
        }
        $this->context->smarty->assign(array(
            'pairing_messages' => $messages,
            'pairing_csrf' => $csrf,
            'pairing_payload' => $payload,
            'pairing_code' => $code,
            'pairing_connections' => ApimoduleAuth::connections($employee),
        ));
        return $this->context->smarty->fetch($this->local_path . 'views/templates/admin/pairing.tpl');
    }

    // ---- AI daily summary settings ---------------------------------------

    const SUMMARY_FORM_TOKEN = 'apimodule_summary_settings';

    /** Handles the settings POST (form CSRF = Tools::hash of a static string) and renders the form. */
    private function renderSummarySettings()
    {
        ApimoduleSummary::ensureTable();
        ApimoduleSummary::ensureSettings();
        ApimoduleLowStock::ensureTable();
        ApimoduleLowStock::ensureSettings();
        $messages = array();
        $post = array();
        if (Tools::isSubmit('submitApimoduleSummary')) {
            $token = Tools::getValue('summary_csrf');
            if (!is_string($token) || !hash_equals(Tools::hash(self::SUMMARY_FORM_TOKEN), $token)) {
                $messages[] = array('type' => 'danger', 'text' => $this->l('Invalid security token. Reload the page and try again.'));
            } else {
                $post = $this->summaryPost();
                $bad = $this->validateSummary($post);
                if ($bad) {
                    $messages[] = array('type' => 'danger', 'text' => $this->l('Settings were not saved. Check the highlighted fields.') . ' (' . implode(', ', $bad) . ')');
                } else {
                    $this->saveSummary($post);
                    $messages[] = array('type' => 'success', 'text' => $this->l('Settings saved.'));
                    $post = array();
                }
            }
        }
        $v = array('token_ttl_days' => isset($post['token_ttl_days']) ? $post['token_ttl_days'] : (string)(ApimoduleAuth::ttlSeconds() / 86400));
        $v['lowstock_status'] = isset($post['lowstock_status']) ? $post['lowstock_status'] : (string)Configuration::getGlobalValue('APIMODULE_LOWSTOCK_STATUS');
        $v['lowstock_threshold'] = isset($post['lowstock_threshold']) ? $post['lowstock_threshold'] : (string)ApimoduleLowStock::threshold();
        foreach (array('summary_status', 'summary_lang', 'summary_time', 'summary_low_stock', 'summary_stuck_states', 'ai_provider', 'ai_base_url', 'ai_model') as $k) {
            $v[$k] = isset($post[$k]) ? $post[$k] : (string)Configuration::get('APIMODULE_' . strtoupper($k));
        }
        $enabledShops = isset($post['summary_shops']) ? $post['summary_shops'] : array_map('intval', preg_split('/\s*,\s*/', (string)Configuration::get('APIMODULE_SUMMARY_SHOPS'), -1, PREG_SPLIT_NO_EMPTY));
        $summary = new ApimoduleSummary();
        $shops = array();
        foreach (Shop::getShops(true) as $shop) {
            $norm = $summary->normalizeStore($shop['id_shop']);
            $shops[] = array('id' => (int)$norm, 'name' => $shop['name'], 'checked' => in_array((int)$norm, array_map('intval', $enabledShops), true) || ($norm === 0 && !$enabledShops));
        }
        $this->context->smarty->assign(array(
            'summary_messages' => $messages,
            'summary_v' => $v,
            'summary_shops' => $shops,
            'summary_csrf' => Tools::hash(self::SUMMARY_FORM_TOKEN),
            'summary_ai_key_set' => (string)Configuration::get('APIMODULE_AI_KEY') !== '',
            'summary_default_stuck' => implode(',', ApimoduleSummary::defaultStuckStates()),
            'summary_cron_url' => $this->context->link->getModuleLink($this->name, 'summarycron', array('cron_token' => Configuration::get('APIMODULE_SUMMARY_CRON_TOKEN')), true),
        ));
        return $this->context->smarty->fetch($this->local_path . 'views/templates/admin/summary_settings.tpl');
    }

    private function summaryPost()
    {
        $p = array();
        foreach (array('summary_lang', 'summary_time', 'summary_low_stock', 'summary_stuck_states', 'ai_provider', 'ai_base_url', 'ai_model', 'ai_key', 'token_ttl_days') as $k) {
            $x = Tools::getValue($k);
            $p[$k] = is_string($x) ? trim($x) : '';
        }
        $p['summary_status'] = Tools::getValue('summary_status') ? '1' : '0';
        $p['lowstock_status'] = Tools::getValue('lowstock_status') ? '1' : '0';
        $x = Tools::getValue('lowstock_threshold');
        $p['lowstock_threshold'] = is_string($x) ? trim($x) : (string)ApimoduleLowStock::threshold(); // field absent (old form): keep the stored value
        $p['ai_key_clear'] = Tools::getValue('ai_key_clear') ? '1' : '0';
        $p['regen_cron'] = Tools::getValue('regen_cron') ? '1' : '0';
        $shops = Tools::getValue('summary_shops');
        $p['summary_shops'] = array();
        foreach ((array)$shops as $s) {
            if (is_scalar($s) && ctype_digit((string)$s)) {
                $p['summary_shops'][] = (int)$s;
            }
        }
        return $p;
    }

    private function validateSummary($p)
    {
        $bad = array();
        if (!in_array($p['summary_lang'], array('uk', 'ru', 'en'), true)) {
            $bad[] = 'summary_lang';
        }
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $p['summary_time'])) {
            $bad[] = 'summary_time';
        }
        if ($p['summary_low_stock'] === '' || !ctype_digit($p['summary_low_stock'])) {
            $bad[] = 'summary_low_stock';
        }
        if ($p['summary_stuck_states'] !== '' && !preg_match('/^\d+(\s*,\s*\d+)*$/', $p['summary_stuck_states'])) {
            $bad[] = 'summary_stuck_states';
        }
        if ($p['lowstock_threshold'] === '' || !ctype_digit($p['lowstock_threshold']) || strlen($p['lowstock_threshold']) > 9) {
            $bad[] = 'lowstock_threshold';
        }
        if (!ctype_digit($p['token_ttl_days']) || (int)$p['token_ttl_days'] < 1 || (int)$p['token_ttl_days'] > 365) {
            $bad[] = 'token_ttl_days';
        }
        if (!in_array($p['ai_provider'], array('', 'openai', 'custom'), true)) {
            $bad[] = 'ai_provider';
        }
        if ($p['ai_base_url'] !== '' && !ApimoduleSummary::aiUrlOk($p['ai_base_url'])) {
            $bad[] = 'ai_base_url';
        }
        if ($p['ai_model'] !== '' && !preg_match('#^[\w.:/-]{1,64}$#', $p['ai_model'])) {
            $bad[] = 'ai_model';
        }
        if ($p['ai_key'] !== '' && (!preg_match('/^[\x21-\x7e]{1,512}$/', $p['ai_key']) || !ApimoduleSummary::canEncrypt())) {
            $bad[] = 'ai_key'; // no whitespace / control characters (header injection); refuse to store it unencrypted
        }
        return $bad;
    }

    private function saveSummary($p)
    {
        $set = function ($k, $v) {
            Configuration::updateValue('APIMODULE_' . $k, $v, false, 0, 0);
        };
        Configuration::updateGlobalValue('APIMODULE_TOKEN_TTL_DAYS', (string)(int)$p['token_ttl_days']);
        $set('SUMMARY_STATUS', $p['summary_status']);
        Configuration::updateGlobalValue('APIMODULE_LOWSTOCK_STATUS', $p['lowstock_status']);
        Configuration::updateGlobalValue('APIMODULE_LOWSTOCK_THRESHOLD', (string)(int)$p['lowstock_threshold']);
        $set('SUMMARY_LANG', $p['summary_lang']);
        $set('SUMMARY_TIME', $p['summary_time']);
        $set('SUMMARY_LOW_STOCK', (string)(int)$p['summary_low_stock']);
        $set('SUMMARY_STUCK_STATES', preg_replace('/\s+/', '', $p['summary_stuck_states']));
        $set('SUMMARY_SHOPS', implode(',', array_unique($p['summary_shops'])));
        $set('AI_PROVIDER', $p['ai_provider']);
        $set('AI_BASE_URL', $p['ai_base_url']);
        $set('AI_MODEL', $p['ai_model']);
        if ($p['regen_cron'] === '1') {
            $set('SUMMARY_CRON_TOKEN', bin2hex(ApimoduleSummary::randomBytes(16)));
        }
        if ($p['ai_key_clear'] === '1') {
            $set('AI_KEY', '');
        } elseif ($p['ai_key'] !== '') { // blank = keep the stored key; the key is never rendered back
            $set('AI_KEY', ApimoduleSummary::encrypt($p['ai_key']));
        }
    }

    /** Base URL the push payload carries as site_url. */
    public function pushSiteUrl()
    {
        return $this->getBaseUrl();
    }

    /**
     * @see Module::install()
     */
    public function install()
    {
        /* Adds Module */
        if (parent::install()) {
            if ($this->createTables()
                && $this->registerHook('actionValidateOrder')
                && $this->registerHook('actionCustomerAccountAdd')
                && $this->registerHook('actionOrderStatusPostUpdate')
                && $this->registerHook('actionUpdateQuantity')) {
                return true;
            }
        }

        return false;
    }


    /**
     * @see Module::uninstall()
     */
    public function uninstall()
    {
        /* Deletes Module */
        if (parent::uninstall()) {
            /* Deletes tables */
            $res = $this->deleteTables();

            return (bool)$res;
            // return true;
        }

        return false;
    }

    /**
     * Creates tables
     */
    protected function createTables()
    {
        // Slides configuration
        ApimoduleSummary::ensureTable();
        ApimoduleSummary::ensureSettings();
        ApimoduleAuth::ensureSchema(); // token + login-attempt tables
        ApimoduleLowStock::ensureTable();
        ApimoduleLowStock::ensureSettings();

        return true;
    }

    public function hookActionValidateOrder($output)
    {
        $order = $output['order'];
        $body = 'You have a new order! ' . number_format($order->total_paid, 2, '.', '');

        $this->sendNotifications([
                'action' => 'place_new_order',
                'body' => $body,
                'data' => [
                    'order_id' => $order->id,
                    'total' => number_format($order->total_paid, 2, '.', ''),
                    'currency_code' => $output['currency']->iso_code,
                    'site_url' => $this->getBaseUrl()
                ]
            ]
        );
    }

    public function hookActionCustomerAccountAdd($output)
    {
        $body = $output['newCustomer']->firstname;

        $this->sendNotifications([
                'action' => 'new_customer',
                'body' => $body,
                'data' => [
                    'customer_id' => $output['newCustomer']->id,
                    'customer_firstname' => $output['newCustomer']->firstname,
                    'site_url' => $this->getBaseUrl()
                ]
            ]
        );
    }

    public function hookActionOrderStatusPostUpdate($output)
    {
        if ($output['oldOrderStatus']->id) {
            $body = $output['newOrderStatus']->name;

            $this->sendNotifications([
                    'action' => 'order_status_changed',
                    'body' => $body,
                    'data' => [
                        'order_id' => $output['id_order'],
                        'order_status' => $body,
                        'site_url' => $this->getBaseUrl()   
                    ]
                ]
            );
        }
    }

    /** Low stock push (feature off by default); see ApimoduleLowStock::onQuantity. */
    public function hookActionUpdateQuantity($params)
    {
        ApimoduleLowStock::onQuantity($this, $params);
    }

    // check.pinta.com.ua (sites, devices, push limit, FCM access token). Override for a stage server with
    // define('PINTA_CHECK_URL', 'https://...'); in config/defines.inc.php.
    private function checkUrl($path)
    {
        return rtrim(defined('PINTA_CHECK_URL') ? PINTA_CHECK_URL : 'https://check.pinta.com.ua', '/') . $path;
    }

    private function checkUserAgent()
    {
        return 'PintaMobileAdmin/' . $this->version . ' (prestashop/' . _PS_VERSION_ . ')';
    }

    /**
     * Key of the Pinta push service. Set by the shop owner, e.g. in config/defines.inc.php:
     * define('PINTA_MOBILE_API_KEY', '...'); (or the APIMODULE_PINTA_API_KEY configuration value).
     * Without it push notifications and device listing are off; the mobile API itself keeps working.
     */
    public function getApiAccessKey()
    {
        if (defined('PINTA_MOBILE_API_KEY') && (string)PINTA_MOBILE_API_KEY !== '') {
            return (string)PINTA_MOBILE_API_KEY;
        }
        return (string)Configuration::get('APIMODULE_PINTA_API_KEY');
    }

    public function sendNotifications($msg_data)
    {
        $site_info = $this->getSiteInfo();
        if (!$site_info) {
            return; // no push service key or service unreachable
        }
        $site_id = $site_info['site_id'];
        $get_push_limit = $this->getPushLimit($site_id);
        $is_limit_exeded = isset($get_push_limit['isLimitExeded']) ? $get_push_limit['isLimitExeded'] : true;
        $devices = $site_info['devices'];
        $access_token = $this->getAccessToken();

        if ($devices && $access_token) {            
            $msg_ios = $this->createMessageIos($msg_data);
            $msg_android = $this->createMessageAndroid($msg_data);

            if (!$is_limit_exeded) {
                foreach ($devices as $device) {
                    $fields = ['message' => $device['device_platform'] == 'ios' ? $msg_ios : $msg_android];
                    $fields['message']['token'] = $device['device_token'];
                    $this->sendCurl($fields, $access_token, $site_id);
                }
            }
        }
    }

    private function createMessageIos($msg_data) {
        return [
            'notification' => [
                'title' => $this->getBaseUrl(),
                'body'=> $msg_data['body']
            ],
            'apns' => [
                'headers' => [
                    'apns-priority' => '10',
                ],
                'payload' => [
                    'aps' => [
                        'alert' => [
                          'title' => $this->getBaseUrl(),
                          'body'=> $msg_data['body']
                        ],
                        'sound' => 'default',
                        'content-available' => 1,
                        'mutable-content' => 1,
                    ],
                ],
            ],   
            'data' => [
                $msg_data['action'] => json_encode($msg_data['data']),
                'event_type' => $msg_data['action']
            ]
        ];
    }

    private function createMessageAndroid($msg_data) {
        return [
            'notification' => [
                'title' => $this->getBaseUrl(),
                'body'=> $msg_data['body']
            ],
            'android' => [
                'priority' => 'high',
            ],
            'data' => [
                $msg_data['action'] => json_encode($msg_data['data']),
                'event_type' => $msg_data['action']
            ]
        ];
    }

    private function getSiteInfo() {
        if ($this->getApiAccessKey() === '') {
            return false;
        }
        $base_url = $this->getBaseUrl();
        $url = $this->checkUrl('/api/site') . '?url=' . $base_url;

        $headers = [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $this->getApiAccessKey(), 'User-Agent: ' . $this->checkUserAgent()
        ];

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        $response = curl_exec($ch);
        curl_close($ch);

        $result = json_decode($response, true);
        if ($result['success']) {
            if (isset($result['data'][0]['devices']) && $result['data'][0]['devices']) {
                $server_time_zone = new DateTimeZone(date_default_timezone_get());
                foreach ($result['data'][0]['devices'] as $device) {
                    $created_at = new DateTime($device['createdAt'], new DateTimeZone('UTC'));
                    $created_at->setTimezone($server_time_zone);
                    $created_at_formatted = $created_at->format('d.m.Y H:i:s');
                    $devices[] = [
                        'device_id' => $device['deviceId'],
                        'device_model' => $device['deviceName'],
                        'device_token' => $device['fcmToken'],
                        'device_platform' => $device['platform'],
                        'created_at' => $created_at_formatted
                    ];
                }
            } else {
                $devices = [];
            }
            $site_id = $result['data'][0]['id'] ?? '';
            $site_token = $result['data'][0]['siteToken'] ?? '';
            $account_type = $result['data'][0]['accountType'] ?? '';
            $push_count = $result['data'][0]['pushCount'] ?? 0;

            return compact('devices', 'site_id', 'site_token', 'account_type', 'push_count');
        }

        return false;
    }

    public function deleteDevice($device_id, $site_id)
    {
        if ($this->getApiAccessKey() === '') {
            return false;
        }
        $url = $this->checkUrl('/api/device') . '?deviceId=' . urlencode($device_id) . '&siteId=' . urlencode($site_id);

        $headers = [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $this->getApiAccessKey(), 'User-Agent: ' . $this->checkUserAgent()
        ];

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        $response = curl_exec($ch);
        curl_close($ch);
        $result = json_decode($response, true);

        if (isset($result['success']) && $result['success'] == true) {
            return true;
        }

        return false;
    }

    private function getAccessToken() {
        if ($this->getApiAccessKey() === '') {
            return null;
        }
        $url = $this->checkUrl('/api/auth');

        $headers = [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $this->getApiAccessKey(), 'User-Agent: ' . $this->checkUserAgent()
        ];

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        $response = curl_exec($ch);
        curl_close($ch);

        $data = json_decode($response, true);
        if (isset($data['accessToken']) && $data['accessToken']) {
            $access_token = $data['accessToken'];
        } else {
            $access_token = null;   
        }
    
        return $access_token;
    }

    private function sendCurl($fields, $access_token, $site_id)
    {
        $project_id = 'pinta-7691f';

        $headers = [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $access_token
        ];
    
        $ch = curl_init('https://fcm.googleapis.com/v1/projects/' . $project_id . '/messages:send');
    
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($fields));
        $response = curl_exec($ch);
        $result = json_decode($response, true);
        if (!isset($result['error']) && isset($result['name'])) {
            $this->incrementPushCount($site_id, 1);
        }
        curl_close($ch);
    }

    private function incrementPushCount($site_id, $push_count)
    {
        if ($this->getApiAccessKey() === '') {
            return;
        }
        $url = $this->checkUrl('/api/site/push');

        $headers = [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $this->getApiAccessKey(), 'User-Agent: ' . $this->checkUserAgent()
        ];

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(['id' => $site_id, 'pushCount' => $push_count]));
        curl_exec($ch);
        curl_close($ch);
    }

    private function getPushLimit($site_id)
    {
        if ($this->getApiAccessKey() === '') {
            return false;
        }
        $url = $this->checkUrl('/api/site/push') . '?id=' . $site_id;

        $headers = [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $this->getApiAccessKey(), 'User-Agent: ' . $this->checkUserAgent()
        ];

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        $response = curl_exec($ch);
        curl_close($ch);

        $result = json_decode($response, true);
        return $result;
    }

    private function getBaseUrl()
    {
        $protocol = 'http' . (empty($_SERVER['HTTPS']) ? '' : 's');
        if ($protocol == 'http') {
            $baseUrl = $this->context->shop->getBaseURL(false);
        } else {
            $baseUrl = $this->context->shop->getBaseURL(true);
        }
        return rtrim($baseUrl, '/');
    }

    /**
     * deletes tables
     */
    protected function deleteTables()
    {
        return Db::getInstance()->execute('
			DROP TABLE IF EXISTS `' . _DB_PREFIX_ . 'apimodule_user_token`;
		') && Db::getInstance()->execute('DROP TABLE IF EXISTS `' . _DB_PREFIX_ . ApimoduleSummary::TABLE . '`') && Db::getInstance()->execute('DROP TABLE IF EXISTS `' . _DB_PREFIX_ . ApimoduleAuth::ATTEMPTS . '`') && Db::getInstance()->execute('DROP TABLE IF EXISTS `' . _DB_PREFIX_ . ApimoduleAuth::PAIRING . '`') && Configuration::deleteByName('APIMODULE_AUTH_SCHEMA') && Configuration::deleteByName('APIMODULE_TOKEN_TTL_DAYS') && Db::getInstance()->execute('DROP TABLE IF EXISTS `' . _DB_PREFIX_ . ApimoduleLowStock::TABLE . '`') && ApimoduleLowStock::deleteSettings() && ApimoduleSummary::deleteSettings();
    }
}

