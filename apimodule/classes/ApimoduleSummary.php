<?php
/**
 * AI daily summary: metrics, deterministic text, optional AI text, cache.
 * Same contract as the OpenCart module (docs/ai-daily-summary-api.md). PHP 5.6-safe syntax on purpose.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class ApimoduleSummary
{
    const TABLE = 'apimodule_ai_summary';
    const STUCK_HOURS = 24;
    const MAX_LIST = 10;
    const AI_MAX_AGE_DAYS = 31;
    const MAX_AGE_DAYS = 400;

    /** Setting keys kept in ps_configuration (global scope), without the APIMODULE_ prefix. */
    public static $keys = array('SUMMARY_STATUS', 'SUMMARY_LANG', 'SUMMARY_TIME', 'SUMMARY_LOW_STOCK', 'SUMMARY_STUCK_STATES',
        'SUMMARY_CRON_TOKEN', 'SUMMARY_SHOPS', 'AI_PROVIDER', 'AI_BASE_URL', 'AI_MODEL', 'AI_KEY');

    public function cfg($key, $default = '')
    {
        $v = Configuration::get('APIMODULE_' . strtoupper($key));
        if ($v === false || $v === null || $v === '') {
            return $default;
        }
        return $key === 'ai_key' ? self::decrypt($v) : $v;
    }

    /** The AI key is stored encrypted with the install's cookie key (PhpEncryption), prefixed so a plain legacy value still reads. */
    public static function encrypt($plain)
    {
        if ($plain === '' || !class_exists('PhpEncryption') || !defined('_NEW_COOKIE_KEY_')) {
            return $plain;
        }
        $e = new PhpEncryption(_NEW_COOKIE_KEY_);
        return 'enc:' . $e->encrypt($plain);
    }

    public static function canEncrypt()
    {
        return class_exists('PhpEncryption') && defined('_NEW_COOKIE_KEY_');
    }

    public static function decrypt($stored)
    {
        if (strpos($stored, 'enc:') !== 0) {
            return $stored;
        }
        if (!class_exists('PhpEncryption') || !defined('_NEW_COOKIE_KEY_')) {
            return '';
        }
        try {
            $e = new PhpEncryption(_NEW_COOKIE_KEY_);
            return (string)$e->decrypt(substr($stored, 4));
        } catch (Exception $ex) {
            return '';
        }
    }

    public static function defaultStuckStates()
    {
        $ids = array();
        foreach (array('PS_OS_CHEQUE', 'PS_OS_BANKWIRE', 'PS_OS_PAYMENT', 'PS_OS_PREPARATION', 'PS_OS_OUTOFSTOCK_UNPAID', 'PS_OS_OUTOFSTOCK_PAID') as $c) {
            $ids[] = (int)Configuration::get($c);
        }
        return array_values(array_filter(array_unique($ids)));
    }

    /** Idempotent: safe on every request (also the upgrade script's job). */
    public static function ensureTable()
    {
        static $done = false;
        if ($done) {
            return true;
        }
        $ok = Db::getInstance()->execute(
            'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . self::TABLE . '` ('
            . '`summary_id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY, '
            . '`id_store` INT NOT NULL DEFAULT 0, '
            . '`summary_date` DATE NOT NULL, '
            . '`lang` VARCHAR(5) NOT NULL, '
            . '`source` VARCHAR(8) NOT NULL, '
            . '`fallback_reason` VARCHAR(32) NOT NULL DEFAULT \'\', '
            . '`data` MEDIUMTEXT NOT NULL, '
            . '`created_at` DATETIME NOT NULL, '
            . '`pushed_at` DATETIME DEFAULT NULL, '
            . 'UNIQUE KEY `uniq_summary` (`id_store`, `summary_date`, `lang`)'
            . ') ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8'
        );
        $done = (bool)$ok;
        return $done;
    }

    /** Defaults for a fresh install / an upgrade over files. Never overwrites an existing value. */
    public static function ensureSettings()
    {
        $defaults = array('SUMMARY_STATUS' => '0', 'SUMMARY_LANG' => 'en', 'SUMMARY_TIME' => '08:00', 'SUMMARY_LOW_STOCK' => '3',
            'SUMMARY_STUCK_STATES' => '', 'SUMMARY_SHOPS' => '0', 'AI_PROVIDER' => '', 'AI_BASE_URL' => '', 'AI_MODEL' => '', 'AI_KEY' => '');
        foreach ($defaults as $k => $v) {
            if (Configuration::get('APIMODULE_' . $k, null, 0, 0) === false) {
                Configuration::updateValue('APIMODULE_' . $k, $v, false, 0, 0);
            }
        }
        if ((string)Configuration::get('APIMODULE_SUMMARY_CRON_TOKEN', null, 0, 0) === '') {
            Configuration::updateValue('APIMODULE_SUMMARY_CRON_TOKEN', bin2hex(self::randomBytes(16)), false, 0, 0);
        }
        return true;
    }

    public static function randomBytes($n)
    {
        return function_exists('random_bytes') ? random_bytes($n) : openssl_random_pseudo_bytes($n);
    }

    public static function deleteSettings()
    {
        foreach (self::$keys as $k) {
            Configuration::deleteByName('APIMODULE_' . $k);
        }
        return true;
    }

    public function tz()
    {
        $name = Configuration::get('PS_TIMEZONE');
        try {
            return new DateTimeZone($name ? $name : 'UTC');
        } catch (Exception $e) {
            return new DateTimeZone('UTC');
        }
    }

    /** store_id 0 = the default shop (as in the OpenCart contract). Returns the normalised id (0 or another shop id) or false when unknown. */
    public function normalizeStore($raw)
    {
        $raw = (string)$raw;
        if ($raw === '') {
            return 0;
        }
        if (!ctype_digit($raw)) {
            return false;
        }
        $id = (int)$raw;
        if ($id === 0 || $id === (int)Configuration::get('PS_SHOP_DEFAULT')) {
            return 0;
        }
        return Db::getInstance()->getValue('SELECT `id_shop` FROM `' . _DB_PREFIX_ . 'shop` WHERE `id_shop` = ' . $id . ' AND `active` = 1 AND `deleted` = 0') ? $id : false;
    }

    private function shopId($store_id)
    {
        return $store_id ? (int)$store_id : (int)Configuration::get('PS_SHOP_DEFAULT');
    }

    public function normalizeLang($lang)
    {
        $lang = strtolower(substr(trim((string)$lang), 0, 2));
        if ($lang === 'ua') {
            $lang = 'uk';
        }
        return in_array($lang, array('uk', 'ru', 'en'), true) ? $lang : false;
    }

    public function defaultLang()
    {
        $l = $this->normalizeLang($this->cfg('summary_lang', 'en'));
        return $l ? $l : 'en';
    }

    public function yesterday()
    {
        $d = new DateTime('now', $this->tz());
        $d->modify('-1 day');
        return $d->format('Y-m-d');
    }

    public function today()
    {
        $d = new DateTime('now', $this->tz());
        return $d->format('Y-m-d');
    }

    private function daysAgo($n)
    {
        $d = new DateTime('now', $this->tz());
        $d->modify('-' . (int)$n . ' days');
        return $d->format('Y-m-d');
    }

    public function validDate($date)
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
            return false;
        }
        return $date <= $this->today() && $date >= $this->daysAgo(self::MAX_AGE_DAYS);
    }

    private function idList($v)
    {
        $out = array();
        foreach ((array)$v as $x) {
            if ((int)$x > 0) {
                $out[] = (int)$x;
            }
        }
        return $out;
    }

    private function pct($cur, $prev)
    {
        if ($prev == 0) {
            return null;
        }
        return round(($cur - $prev) / $prev * 100, 1);
    }

    /** Sales = orders whose CURRENT state is flagged paid or logable (PrestaShop's own "valid order" notion; excludes cancelled/refunded/payment error/awaiting payment). */
    private function salesStateSql($alias)
    {
        return '`' . $alias . '`.`current_state` IN (SELECT `id_order_state` FROM `' . _DB_PREFIX_ . 'order_state` WHERE `paid` = 1 OR `logable` = 1)';
    }

    private function dayStats($shop, $from, $to)
    {
        $r = Db::getInstance()->getRow('SELECT COUNT(*) AS c, COALESCE(SUM(`o`.`total_paid_tax_incl` / IF(`o`.`conversion_rate` > 0, `o`.`conversion_rate`, 1)), 0) AS s FROM `' . _DB_PREFIX_ . 'orders` `o` WHERE '
            . $this->salesStateSql('o') . ' AND `o`.`id_shop` = ' . (int)$shop . ' AND `o`.`date_add` >= \'' . pSQL($from) . '\' AND `o`.`date_add` < \'' . pSQL($to) . '\'');
        if (!$r) {
            throw new Exception('summary query failed'); // must not be cached as a real zero
        }
        $orders = (int)$r['c'];
        $revenue = round((float)$r['s'], 2);
        return array('orders' => $orders, 'revenue' => $revenue, 'aov' => $orders ? round($revenue / $orders, 2) : 0);
    }

    /** executeS() returns false on a SQL error; an empty section must not hide that. */
    private function rows($sql)
    {
        $r = Db::getInstance()->executeS($sql);
        if ($r === false) {
            throw new Exception('summary query failed');
        }
        return $r;
    }

    private function hasTable($table)
    {
        return (bool)Db::getInstance()->executeS('SHOW TABLES LIKE \'' . pSQL(_DB_PREFIX_ . $table) . '\'');
    }

    public function buildAggregates($store_id, $date)
    {
        $store_id = (int)$store_id;
        $shop = $this->shopId($store_id);
        $db = Db::getInstance();
        $tz = $this->tz();
        $day = new DateTime($date . ' 00:00:00', $tz);
        $from = $day->format('Y-m-d H:i:s');
        $next = clone $day;
        $next->modify('+1 day');
        $to = $next->format('Y-m-d H:i:s');
        $pday = clone $day;
        $pday->modify('-7 days');
        $pnext = clone $pday;
        $pnext->modify('+1 day');
        $weekStart = clone $next;
        $weekStart->modify('-7 days');

        $cur = $this->dayStats($shop, $from, $to);
        $prev = $this->dayStats($shop, $pday->format('Y-m-d H:i:s'), $pnext->format('Y-m-d H:i:s'));
        $metrics = array();
        foreach (array('orders', 'revenue', 'aov') as $k) {
            $metrics[$k] = array('value' => $cur[$k], 'previous' => $prev[$k], 'change_pct' => $this->pct($cur[$k], $prev[$k]));
        }

        $idLang = (int)Configuration::get('PS_LANG_DEFAULT');
        $sold = '`o`.`id_shop` = ' . $shop . ' AND ' . $this->salesStateSql('o') . ' AND `o`.`date_add` >= \'%s\' AND `o`.`date_add` < \'%s\'';

        // top 3 products by quantity
        $top = array();
        $rows = $this->rows('SELECT `od`.`product_id`, COALESCE(MAX(`pl`.`name`), MAX(`od`.`product_name`)) AS name, SUM(`od`.`product_quantity`) AS qty FROM `' . _DB_PREFIX_ . 'order_detail` `od` JOIN `' . _DB_PREFIX_ . 'orders` `o` ON (`o`.`id_order` = `od`.`id_order`) LEFT JOIN `' . _DB_PREFIX_ . 'product_lang` `pl` ON (`pl`.`id_product` = `od`.`product_id` AND `pl`.`id_lang` = ' . $idLang . ' AND `pl`.`id_shop` = ' . $shop . ') WHERE '
            . sprintf($sold, pSQL($from), pSQL($to)) . ' GROUP BY `od`.`product_id` ORDER BY qty DESC, `od`.`product_id` ASC LIMIT 3');
        foreach ((array)$rows as $r) {
            $top[] = array('product_id' => (int)$r['product_id'], 'name' => html_entity_decode($r['name'], ENT_QUOTES, 'UTF-8'), 'quantity' => (int)$r['qty'],
                'link' => array('type' => 'product', 'id' => (int)$r['product_id']));
        }

        // low stock among active products sold in the 7 days up to the end of the date (stock management on)
        $threshold = max(0, (int)$this->cfg('summary_low_stock', 3));
        $low = array();
        if (Configuration::get('PS_STOCK_MANAGEMENT')) {
            $rows = $this->rows('SELECT `od`.`product_id`, COALESCE(MAX(`pl`.`name`), MAX(`od`.`product_name`)) AS name FROM `' . _DB_PREFIX_ . 'order_detail` `od` JOIN `' . _DB_PREFIX_ . 'orders` `o` ON (`o`.`id_order` = `od`.`id_order`) JOIN `' . _DB_PREFIX_ . 'product_shop` `ps` ON (`ps`.`id_product` = `od`.`product_id` AND `ps`.`id_shop` = ' . $shop . ' AND `ps`.`active` = 1) LEFT JOIN `' . _DB_PREFIX_ . 'product_lang` `pl` ON (`pl`.`id_product` = `od`.`product_id` AND `pl`.`id_lang` = ' . $idLang . ' AND `pl`.`id_shop` = ' . $shop . ') WHERE '
                . sprintf($sold, pSQL($weekStart->format('Y-m-d H:i:s')), pSQL($to)) . ' GROUP BY `od`.`product_id` ORDER BY `od`.`product_id` ASC LIMIT 2000'); // ponytail: 2000 products sold in a week; stock is read per product, batch it if shops get bigger
            foreach ((array)$rows as $r) {
                // StockAvailable resolves shared-stock shop groups; product-level row (attribute 0) already totals the combinations
                $qty = (int)StockAvailable::getQuantityAvailableByProduct((int)$r['product_id'], 0, $shop);
                if ($qty <= $threshold) {
                    $low[] = array('product_id' => (int)$r['product_id'], 'name' => html_entity_decode((string)$r['name'], ENT_QUOTES, 'UTF-8'), 'quantity' => $qty,
                        'link' => array('type' => 'product', 'id' => (int)$r['product_id']));
                }
            }
            usort($low, array($this, 'cmpLow'));
        }

        // orders stuck in a not-yet-shipped state for more than 24h (last status change = newest order_history row)
        $custom = preg_split('/\s*,\s*/', trim((string)$this->cfg('summary_stuck_states')), -1, PREG_SPLIT_NO_EMPTY);
        $stuckStates = $this->idList($custom ? $custom : self::defaultStuckStates());
        $stuckIds = array();
        $stuckCount = 0;
        if ($stuckStates) {
            $ref = new DateTime('now', $tz);
            $ref->modify('-' . self::STUCK_HOURS . ' hours');
            $rows = $this->rows('SELECT `x`.`id_order` FROM (SELECT `o`.`id_order`, COALESCE((SELECT MAX(`h`.`date_add`) FROM `' . _DB_PREFIX_ . 'order_history` `h` WHERE `h`.`id_order` = `o`.`id_order`), `o`.`date_add`) AS changed FROM `' . _DB_PREFIX_ . 'orders` `o` WHERE `o`.`id_shop` = ' . $shop . ' AND `o`.`current_state` IN (' . implode(',', $stuckStates) . ')) `x` WHERE `x`.`changed` <= \'' . pSQL($ref->format('Y-m-d H:i:s')) . '\' ORDER BY `x`.`changed` ASC, `x`.`id_order` ASC');
            $rows = (array)$rows;
            $stuckCount = count($rows);
            foreach (array_slice($rows, 0, self::MAX_LIST) as $r) {
                $stuckIds[] = array('order_id' => (int)$r['id_order'], 'link' => array('type' => 'order', 'id' => (int)$r['id_order']));
            }
        }

        // abandoned carts: carts of known customers created on the date that never became an order (anonymous visitor carts have no client to open)
        $carts = array('available' => true, 'count' => 0, 'sum' => 0, 'approximate' => true, 'items' => array());
        $rows = $this->rows('SELECT `c`.`id_customer`, SUM(`cp`.`quantity` * `ps`.`price`) AS s FROM `' . _DB_PREFIX_ . 'cart` `c` JOIN `' . _DB_PREFIX_ . 'cart_product` `cp` ON (`cp`.`id_cart` = `c`.`id_cart`) JOIN `' . _DB_PREFIX_ . 'product_shop` `ps` ON (`ps`.`id_product` = `cp`.`id_product` AND `ps`.`id_shop` = ' . $shop . ') WHERE `c`.`id_customer` > 0 AND `c`.`id_shop` = ' . $shop
            . ' AND `c`.`date_add` >= \'' . pSQL($from) . '\' AND `c`.`date_add` < \'' . pSQL($to) . '\' AND NOT EXISTS (SELECT 1 FROM `' . _DB_PREFIX_ . 'orders` `x` WHERE `x`.`id_cart` = `c`.`id_cart`) GROUP BY `c`.`id_customer` ORDER BY s DESC, `c`.`id_customer` ASC');
        $carts['count'] = count($rows);
        foreach ($rows as $i => $r) {
            $carts['sum'] += (float)$r['s'];
            if ($i < self::MAX_LIST) {
                $carts['items'][] = array('customer_id' => (int)$r['id_customer'], 'link' => array('type' => 'client', 'id' => (int)$r['id_customer']));
            }
        }
        $carts['sum'] = round($carts['sum'], 2);

        // reviews: only when the productcomments module keeps its table
        $rv = array('available' => false, 'count' => 0, 'low_rating_count' => 0, 'items' => array());
        if ($this->hasTable('product_comment')) {
            $rv['available'] = true;
            $rows = $this->rows('SELECT `pc`.`id_product_comment`, `pc`.`id_product`, `pc`.`grade` FROM `' . _DB_PREFIX_ . 'product_comment` `pc` WHERE `pc`.`deleted` = 0 AND `pc`.`id_product` IN (SELECT `id_product` FROM `' . _DB_PREFIX_ . 'product_shop` WHERE `id_shop` = ' . $shop . ') AND `pc`.`date_add` >= \'' . pSQL($from) . '\' AND `pc`.`date_add` < \'' . pSQL($to) . '\' ORDER BY `pc`.`grade` ASC, `pc`.`id_product_comment` DESC');
            $rv['count'] = count($rows);
            foreach ($rows as $r) {
                if ((float)$r['grade'] <= 2) { // productcomments keeps grade as FLOAT
                    $rv['low_rating_count']++;
                }
            }
            foreach (array_slice($rows, 0, self::MAX_LIST) as $r) {
                $rv['items'][] = array('review_id' => (int)$r['id_product_comment'], 'product_id' => (int)$r['id_product'], 'rating' => (int)round((float)$r['grade']),
                    'low' => (float)$r['grade'] <= 2, 'link' => array('type' => 'review', 'id' => (int)$r['id_product_comment']));
            }
        }

        $cur_iso = '';
        $cid = (int)Configuration::get('PS_CURRENCY_DEFAULT');
        if ($cid) {
            $cur_iso = (string)$db->getValue('SELECT `iso_code` FROM `' . _DB_PREFIX_ . 'currency` WHERE `id_currency` = ' . $cid);
        }

        return array(
            'date' => $date,
            'store_id' => $store_id,
            'timezone' => $tz->getName(),
            'currency' => $cur_iso,
            'compared_to' => $pday->format('Y-m-d'),
            'metrics' => $metrics,
            'top_products' => $top,
            'low_stock' => array('threshold' => $threshold, 'count' => count($low), 'items' => array_slice($low, 0, self::MAX_LIST)),
            'stuck_orders' => array('threshold_hours' => self::STUCK_HOURS, 'count' => $stuckCount, 'items' => $stuckIds),
            'abandoned_carts' => $carts,
            'reviews' => $rv
        );
    }

    public function cmpLow($a, $b)
    {
        return $a['quantity'] === $b['quantity'] ? $a['product_id'] - $b['product_id'] : $a['quantity'] - $b['quantity'];
    }

    // ---- HTTP helpers shared by the two front controllers ------------------

    public static function param($name)
    {
        $v = Tools::getValue($name);
        return is_string($v) ? trim($v) : '';
    }

    public static function reply($http, $payload)
    {
        if (function_exists('ini_set')) {
            @ini_set('serialize_precision', '-1'); // 58.8, not 58.799999999999997
        }
        while (ob_get_level() > 0) {
            @ob_end_clean(); // notices printed earlier must not corrupt the JSON
        }
        if (!headers_sent()) {
            http_response_code($http);
            header('Content-Type: application/json');
        }
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            $json = '{"version":2,"status":false,"error_code":"internal_error","error":"Could not encode the response."}';
        }
        die($json);
    }

    /** Every error is HTTP 200 + status:false + error_code (app contract); $http is kept only to document the intent at call sites. */
    public static function fail($http, $code, $message)
    {
        self::reply(200, array('version' => 2, 'status' => false, 'error_code' => $code, 'error' => $message));
    }

    // ---- text -----------------------------------------------------------

    private function plural($n, $forms, $lang)
    {
        $n = abs((int)$n);
        if ($lang === 'en') {
            return $n === 1 ? $forms[0] : $forms[2];
        }
        $m10 = $n % 10;
        $m100 = $n % 100;
        if ($m10 === 1 && $m100 !== 11) {
            return $forms[0];
        }
        if ($m10 >= 2 && $m10 <= 4 && ($m100 < 12 || $m100 > 14)) {
            return $forms[1];
        }
        return $forms[2];
    }

    private function money($v)
    {
        return number_format((float)$v, 2, '.', ' ');
    }

    private function sign($p)
    {
        return ($p > 0 ? '+' : '') . rtrim(rtrim(number_format($p, 1, '.', ''), '0'), '.') . '%';
    }

    public function templateText($a, $lang)
    {
        $L = array(
            'uk' => array(
                'order' => array('замовлення', 'замовлення', 'замовлень'), 'pcs' => 'шт',
                'sales' => '%s: %d %s, виручка %s %s, середній чек %s %s.',
                'cmp' => 'До того ж дня тижня раніше (%s): замовлення %s, виручка %s, середній чек %s.',
                'nocmp' => 'Порівняння недоступне: за той самий день тиждень тому продажів не було.',
                'top' => 'Топ товарів за кількістю: %s.', 'notop' => 'Продажів товарів за цей день не було.',
                'low' => 'Закінчуються (залишок ≤ %d, серед проданих за тиждень): %s.', 'nolow' => 'Товарів з малим залишком серед проданих за тиждень немає.',
                'stuck' => 'Замовлень, що понад %d год у статусі «очікує/в обробці»: %d (№ %s).', 'nostuck' => 'Застряглих замовлень (понад %d год) немає.',
                'cart' => 'Покинуті кошики: %d на суму близько %s %s.',
                'rev' => 'Нових відгуків: %d, з них з оцінкою 1-2: %d.', 'norev' => 'Нових відгуків за цей день немає.',
                'na' => 'н/д'
            ),
            'ru' => array(
                'order' => array('заказ', 'заказа', 'заказов'), 'pcs' => 'шт',
                'sales' => '%s: %d %s, выручка %s %s, средний чек %s %s.',
                'cmp' => 'К тому же дню недели ранее (%s): заказы %s, выручка %s, средний чек %s.',
                'nocmp' => 'Сравнение недоступно: в тот же день неделю назад продаж не было.',
                'top' => 'Топ товаров по количеству: %s.', 'notop' => 'Продаж товаров за этот день не было.',
                'low' => 'Заканчиваются (остаток ≤ %d, среди проданных за неделю): %s.', 'nolow' => 'Товаров с малым остатком среди проданных за неделю нет.',
                'stuck' => 'Заказов, которые более %d ч в статусе «ожидает/в обработке»: %d (№ %s).', 'nostuck' => 'Застрявших заказов (более %d ч) нет.',
                'cart' => 'Брошенные корзины: %d на сумму около %s %s.',
                'rev' => 'Новых отзывов: %d, из них с оценкой 1-2: %d.', 'norev' => 'Новых отзывов за этот день нет.',
                'na' => 'н/д'
            ),
            'en' => array(
                'order' => array('order', 'orders', 'orders'), 'pcs' => 'pcs',
                'sales' => '%s: %d %s, revenue %s %s, average order value %s %s.',
                'cmp' => 'Versus the same weekday a week earlier (%s): orders %s, revenue %s, AOV %s.',
                'nocmp' => 'No comparison available: there were no sales on the same weekday a week earlier.',
                'top' => 'Top products by quantity: %s.', 'notop' => 'No products were sold that day.',
                'low' => 'Running low (stock <= %d, among products sold this week): %s.', 'nolow' => 'No low-stock products among this week\'s sellers.',
                'stuck' => 'Orders stuck in pending/processing for over %d h: %d (#%s).', 'nostuck' => 'No orders stuck for over %d h.',
                'cart' => 'Abandoned carts: %d worth about %s %s.',
                'rev' => 'New reviews: %d, of which rated 1-2: %d.', 'norev' => 'No new reviews that day.',
                'na' => 'n/a'
            )
        );
        $t = $L[$lang];
        $m = $a['metrics'];
        $cur = $a['currency'];
        $dd = date('d.m.Y', strtotime($a['date']));
        $out = array();

        $b = sprintf($t['sales'], $dd, $m['orders']['value'], $this->plural($m['orders']['value'], $t['order'], $lang), $this->money($m['revenue']['value']), $cur, $this->money($m['aov']['value']), $cur);
        $cmp = array();
        foreach (array('orders', 'revenue', 'aov') as $k) {
            $cmp[] = $m[$k]['change_pct'] === null ? $t['na'] : $this->sign($m[$k]['change_pct']);
        }
        $anyPrev = $m['orders']['previous'] > 0;
        $b .= ' ' . ($anyPrev ? sprintf($t['cmp'], date('d.m.Y', strtotime($a['compared_to'])), $cmp[0], $cmp[1], $cmp[2]) : $t['nocmp']);
        $out[] = $b;

        if ($a['top_products']) {
            $parts = array();
            foreach ($a['top_products'] as $p) {
                $parts[] = $p['name'] . ' — ' . $p['quantity'] . ' ' . $t['pcs'];
            }
            $out[] = sprintf($t['top'], implode('; ', $parts));
        } else {
            $out[] = $t['notop'];
        }

        if ($a['low_stock']['count']) {
            $parts = array();
            foreach ($a['low_stock']['items'] as $p) {
                $parts[] = $p['name'] . ' (' . $p['quantity'] . ')';
            }
            $out[] = sprintf($t['low'], $a['low_stock']['threshold'], implode(', ', $parts));
        } else {
            $out[] = $t['nolow'];
        }

        if ($a['stuck_orders']['count']) {
            $ids = array();
            foreach ($a['stuck_orders']['items'] as $s) {
                $ids[] = $s['order_id'];
            }
            $out[] = sprintf($t['stuck'], $a['stuck_orders']['threshold_hours'], $a['stuck_orders']['count'], implode(', ', $ids));
        } else {
            $out[] = sprintf($t['nostuck'], $a['stuck_orders']['threshold_hours']);
        }

        if ($a['abandoned_carts']['available'] && $a['abandoned_carts']['count']) {
            $out[] = sprintf($t['cart'], $a['abandoned_carts']['count'], $this->money($a['abandoned_carts']['sum']), $cur);
        }

        if ($a['reviews']['available']) {
            $out[] = $a['reviews']['count'] ? sprintf($t['rev'], $a['reviews']['count'], $a['reviews']['low_rating_count']) : $t['norev'];
        }

        return $out;
    }

    // ---- AI -------------------------------------------------------------

    /** https only; plain http just for local development hosts, so the API key never travels in clear text over a network. */
    public static function aiUrlOk($url)
    {
        return (bool)preg_match('#^(https://[^\s/@]+|http://(localhost|127\.0\.0\.1|\[::1\]|host\.docker\.internal)(:\d+)?)(/\S*)?$#i', $url);
    }

    /** An https provider must resolve to public addresses only (no cloud metadata / intranet); the local dev hosts allowed by aiUrlOk stay exempt. */
    public static function aiHostPublic($url)
    {
        if (stripos($url, 'http://') === 0) {
            return true;
        }
        $host = trim((string)parse_url($url, PHP_URL_HOST), '[]');
        if ($host === '' || strcasecmp($host, 'localhost') === 0) {
            return false;
        }
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? array($host) : (array)@gethostbynamel($host);
        if (!$ips) {
            return false;
        }
        foreach ($ips as $ip) {
            if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return false;
            }
        }
        return true; // ponytail: IPv4 names only and no DNS pinning (rebinding); CURLOPT_RESOLVE if this ever faces untrusted admins
    }

    public function aiEnabled()
    {
        return $this->cfg('ai_provider') !== '' && $this->cfg('ai_model') !== '' && $this->cfg('ai_key') !== '';
    }

    /** Store-controlled text going to a third party: no control characters, bounded length. */
    private static function cleanName($n)
    {
        return Tools::substr(trim(preg_replace('/[\x00-\x1f\x7f]+/', ' ', (string)$n)), 0, 80);
    }

    /** Whitelist: counts, sums and product names only. No ids, customers, addresses, review text or authors. */
    public function aiPayload($a)
    {
        $p = array(
            'date' => $a['date'],
            'currency' => $a['currency'],
            'metrics' => $a['metrics'],
            'compared_to_date' => $a['compared_to'],
            'top_products' => array(),
            'low_stock' => array('threshold' => $a['low_stock']['threshold'], 'count' => $a['low_stock']['count'], 'items' => array()),
            'stuck_orders' => array('threshold_hours' => $a['stuck_orders']['threshold_hours'], 'count' => $a['stuck_orders']['count'])
        );
        if ($a['reviews']['available']) {
            $p['reviews'] = array('count' => $a['reviews']['count'], 'low_rated_count' => $a['reviews']['low_rating_count']);
        }
        foreach ($a['top_products'] as $x) {
            $p['top_products'][] = array('name' => self::cleanName($x['name']), 'quantity' => $x['quantity']);
        }
        foreach ($a['low_stock']['items'] as $x) {
            $p['low_stock']['items'][] = array('name' => self::cleanName($x['name']), 'quantity' => $x['quantity']);
        }
        if ($a['abandoned_carts']['available']) {
            $p['abandoned_carts'] = array('count' => $a['abandoned_carts']['count'], 'approx_sum' => $a['abandoned_carts']['sum']);
        }
        return $p;
    }

    /** Every number in $text as a list of candidate float readings (decimal comma vs thousands separator is ambiguous). */
    private function numbersIn($text)
    {
        $out = array();
        $re = '/\d{1,3}(?:[ \x{00A0}\x{202F}]\d{3})+(?:[.,]\d{1,2})?(?!\d)|\d{1,3}(?:,\d{3})+(?:\.\d+)?|\d{1,3}(?:\.\d{3})+,\d{1,2}|\d+(?:[.,]\d+)?/u';
        if (preg_match_all($re, $text, $mm)) {
            foreach ($mm[0] as $tok) {
                $plain = preg_replace('/[ \x{00A0}\x{202F}]/u', '', $tok);
                $c = array();
                if (preg_match('/^\d{1,3}(\.\d{3})+,\d{1,2}$/', $plain)) {
                    $c[] = (float)str_replace(',', '.', str_replace('.', '', $plain));
                } else {
                    $c[] = (float)str_replace(',', '.', $plain);
                    if (preg_match('/^\d{1,3}(,\d{3})+(\.\d+)?$/', $plain) || preg_match('/^\d+,\d{3}$/', $plain)) {
                        $c[] = (float)str_replace(',', '', $plain);
                    }
                }
                $out[] = $c;
            }
        }
        return $out;
    }

    private function collectAllowed($v, &$allowed)
    {
        if (is_array($v)) {
            foreach ($v as $x) {
                $this->collectAllowed($x, $allowed);
            }
        } elseif (is_int($v) || is_float($v)) {
            $v = abs($v);
            foreach (array($v, round($v), round($v, 1), round($v, 2)) as $x) {
                $allowed[] = (float)$x;
            }
        } elseif (is_string($v) && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) { // dates are handled separately
            foreach ($this->numbersIn($v) as $cands) {
                $allowed[] = $cands[0];
            }
        }
    }

    private function collectPct($v, &$pcts)
    {
        foreach (array('orders', 'revenue', 'aov') as $k) {
            if (isset($v['metrics'][$k]['change_pct']) && $v['metrics'][$k]['change_pct'] !== null) {
                $c = (float)$v['metrics'][$k]['change_pct'];
                $pcts[] = $c;
                $pcts[] = round($c);
            }
        }
    }

    /** True only if every number in $text occurs in the payload (or is a fixed constant of the prompt). */
    public function numbersValid($text, $payload)
    {
        $allowed = array(24, 7);
        $this->collectAllowed($payload, $allowed);

        // the two dates may appear as dd.mm.yyyy, yyyy-mm-dd or dd.mm - and only in those shapes
        foreach (array('date', 'compared_to_date') as $k) {
            if (!empty($payload[$k]) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $payload[$k], $d)) {
                $text = str_replace($payload[$k], ' ', $text);
                $text = preg_replace('/(?<![\d.])' . $d[3] . '\.' . $d[2] . '\.' . $d[1] . '(?!\d)/', ' ', $text);
                $text = preg_replace('/(?<![\d.])' . $d[3] . '\.' . $d[2] . '(?![\d]|\.\d)/', ' ', $text);
            }
        }

        // a explicit sign before a percentage must match the sign of a real change_pct
        $pcts = array();
        $this->collectPct($payload, $pcts);
        if (preg_match_all('/([+\-\x{2212}\x{2013}])\s?(\d+(?:[.,]\d+)?)\s?%/u', $text, $sm, PREG_SET_ORDER)) {
            foreach ($sm as $m) {
                $val = (float)str_replace(',', '.', $m[2]);
                $signed = $m[1] === '+' ? $val : -$val;
                $ok = false;
                foreach ($pcts as $p) {
                    if (abs($p - $signed) < 0.06) {
                        $ok = true;
                    }
                }
                if (!$ok) {
                    return false;
                }
            }
        }

        foreach ($this->numbersIn($text) as $cands) {
            $ok = false;
            foreach ($cands as $c) {
                foreach ($allowed as $al) {
                    if (abs($c - $al) < 0.005) {
                        $ok = true;
                        break 2;
                    }
                }
            }
            if (!$ok) {
                return false;
            }
        }
        return true;
    }

    private function parseBullets($content)
    {
        $lines = array();
        $all = array();
        foreach (preg_split('/\r\n|\r|\n/', (string)$content) as $line) {
            $clean = trim(preg_replace('/^\s*(?:[-*\x{2022}]|\d+[.)])\s*/u', '', $line));
            if ($clean === '') {
                continue;
            }
            $all[] = $clean;
            if (preg_match('/^\s*(?:[-*\x{2022}]|\d+[.)])\s/u', $line)) {
                $lines[] = $clean; // a preamble such as "Here is your summary:" has no marker and is dropped
            }
        }
        return $lines ? $lines : $all;
    }


    /** Returns array(bullets|null, reason). Never throws, never logs the key. */
    public function aiText($a, $lang, $override = null)
    {
        if (!$this->aiEnabled()) {
            return array(null, 'ai_disabled');
        }
        $base = trim($this->cfg('ai_base_url', 'https://api.openai.com/v1'));
        if (!self::aiUrlOk($base) || !self::aiHostPublic($base)) {
            return array(null, 'ai_error');
        }
        $names = array('uk' => 'Ukrainian', 'ru' => 'Russian', 'en' => 'English');
        $payload = $this->aiPayload($a);
        $system = 'You write a short daily sales summary for an online store owner. Use ONLY the numbers present in the JSON the user sends; '
            . 'never invent, estimate, round differently or compute new numbers, and never mention facts that are not in the JSON. '
            . 'Percentages are given as change_pct (null means no comparison available). Write between 4 and 6 bullet lines, each starting with "- ", '
            . 'one sentence each, in ' . $names[$lang] . '. Never write star ratings as digits (say "low ratings"). Output nothing except the bullet lines.';
        $body = json_encode(array(
            'model' => $this->cfg('ai_model'),
            'temperature' => 0.2,
            'messages' => array(
                array('role' => 'system', 'content' => $system),
                array('role' => 'user', 'content' => json_encode($payload, JSON_UNESCAPED_UNICODE))
            )
        ));
        $ch = curl_init(rtrim($base, '/') . '/chat/completions');
        curl_setopt_array($ch, array(
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 25,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_BUFFERSIZE => 16384,
            CURLOPT_NOPROGRESS => false,
            CURLOPT_PROGRESSFUNCTION => function ($r, $dt, $d, $ut, $u) { return $d > 1048576 ? 1 : 0; }, // abort a response over 1 MB
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->cfg('ai_key'))
        ));
        $resp = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if (PHP_VERSION_ID < 80000) {
            curl_close($ch); // no-op since 8.0, deprecated in 8.5
        }
        if ($resp === false || $code < 200 || $code >= 300) {
            return array(null, 'ai_error');
        }
        $j = json_decode($resp, true);
        $content = isset($j['choices'][0]['message']['content']) && is_string($j['choices'][0]['message']['content']) ? $j['choices'][0]['message']['content'] : '';
        $lines = $this->parseBullets($content);
        if (count($lines) < 4 || count($lines) > 6) {
            return array(null, 'ai_bad_format');
        }
        if (!$this->numbersValid(implode("\n", $lines), $payload)) {
            return array(null, 'ai_invalid_numbers');
        }
        return array($lines, '');
    }

    // ---- cache + orchestration -----------------------------------------

    public function getCached($store_id, $date, $lang)
    {
        self::ensureTable();
        $row = Db::getInstance()->getRow('SELECT * FROM `' . _DB_PREFIX_ . self::TABLE . '` WHERE `id_store` = ' . (int)$store_id . ' AND `summary_date` = \'' . pSQL($date) . '\' AND `lang` = \'' . pSQL($lang) . '\'');
        return $row ? $row : null;
    }

    private function isStale($row)
    {
        $age = time() - strtotime($row['created_at']);
        if ($row['summary_date'] >= $this->today() && $age > 600) {
            return true; // day still in progress
        }
        if (strtotime($row['created_at']) < strtotime($row['summary_date'] . ' +26 hours')) {
            return true; // built before late payments of that day were booked
        }
        return $row['fallback_reason'] === 'ai_error' && $this->aiEnabled() && $age > 900;
    }

    /** Returns the response body with cache = hit|miss. */
    public function get($store_id, $date, $lang, $refresh = false)
    {
        if (function_exists('ini_set')) {
            @ini_set('serialize_precision', '-1'); // JSON floats as 58.8, not 58.799999999999997 (cache, AI payload, response)
        }
        $row = $this->getCached($store_id, $date, $lang);
        if ($row && $refresh && time() - strtotime($row['created_at']) < 60) {
            $refresh = false; // a refresh storm must not become an AI-cost storm
        }
        if ($row && !$refresh && !$this->isStale($row)) {
            $data = json_decode($row['data'], true);
            if (is_array($data)) {
                $data['cache'] = 'hit';
                $data['generated_at'] = $row['created_at'];
                return $data;
            }
        }
        // single flight per store/date/lang: concurrent misses must not each pay for an AI call and a PHP worker
        $db = Db::getInstance();
        $lock = 'apimodule_sum_' . md5($store_id . '|' . $date . '|' . $lang);
        $held = (int)$db->getValue('SELECT GET_LOCK(\'' . pSQL($lock) . '\', 30)') === 1; // on timeout go on anyway: a slow double build beats a hang
        try {
            $row2 = $this->getCached($store_id, $date, $lang);
            if ($row2 && (!$row || $row2['created_at'] !== $row['created_at'])) { // somebody rebuilt it while we waited
                $data = json_decode($row2['data'], true);
                if (is_array($data)) {
                    $data['cache'] = 'hit';
                    $data['generated_at'] = $row2['created_at'];
                    return $data;
                }
            }
            return $this->rebuild($store_id, $date, $lang, $row2 ? $row2 : $row);
        } finally {
            if ($held) {
                $db->getValue('SELECT RELEASE_LOCK(\'' . pSQL($lock) . '\')');
            }
        }
    }

    private function rebuild($store_id, $date, $lang, $row)
    {
        $a = $this->buildAggregates($store_id, $date);
        if ($date >= $this->daysAgo(self::AI_MAX_AGE_DAYS)) {
            list($ai, $reason) = $this->aiText($a, $lang);
        } else {
            $ai = null; // old dates: template only
            $reason = 'ai_disabled';
        }
        $source = $ai ? 'ai' : 'template';
        $text = $ai ? $ai : $this->templateText($a, $lang);
        $now = new DateTime('now', $this->tz());
        $out = array(
            'date' => $a['date'], 'store_id' => $a['store_id'], 'lang' => $lang, 'timezone' => $a['timezone'], 'currency' => $a['currency'],
            'compared_to' => $a['compared_to'],
            'text' => array('source' => $source, 'fallback_reason' => $reason === 'ai_disabled' ? '' : $reason, 'bullets' => $text),
            'metrics' => $a['metrics'], 'top_products' => $a['top_products'], 'low_stock' => $a['low_stock'],
            'stuck_orders' => $a['stuck_orders'], 'abandoned_carts' => $a['abandoned_carts'], 'reviews' => $a['reviews']
        );
        $created = $now->format('Y-m-d H:i:s');
        $json = json_encode($out);
        if ($json === false && defined('JSON_INVALID_UTF8_SUBSTITUTE')) {
            $json = json_encode($out, JSON_INVALID_UTF8_SUBSTITUTE);
        }
        if ($json === false) {
            throw new Exception('summary is not JSON-encodable');
        }
        // pushed_at is not in the UPDATE list: it survives a refresh (one push per store/date/lang) even against a concurrent claimPush
        Db::getInstance()->execute('INSERT INTO `' . _DB_PREFIX_ . self::TABLE . '` (`id_store`, `summary_date`, `lang`, `source`, `fallback_reason`, `data`, `created_at`) VALUES ('
            . (int)$store_id . ', \'' . pSQL($date) . '\', \'' . pSQL($lang) . '\', \'' . pSQL($source) . '\', \'' . pSQL($out['text']['fallback_reason']) . '\', \''
            . pSQL($json, true) . '\', \'' . $created . '\') ON DUPLICATE KEY UPDATE `source` = VALUES(`source`), `fallback_reason` = VALUES(`fallback_reason`), `data` = VALUES(`data`), `created_at` = VALUES(`created_at`)');
        $out['cache'] = 'miss';
        $out['generated_at'] = $created;
        return $out;
    }

    /** Atomic: only the caller that flips pushed_at from NULL sends the push (two overlapping cron hits cannot both win). */
    public function claimPush($store_id, $date, $lang)
    {
        $db = Db::getInstance();
        $db->execute('UPDATE `' . _DB_PREFIX_ . self::TABLE . '` SET `pushed_at` = NOW() WHERE `id_store` = ' . (int)$store_id . ' AND `summary_date` = \'' . pSQL($date) . '\' AND `lang` = \'' . pSQL($lang) . '\' AND `pushed_at` IS NULL');
        return $db->Affected_Rows() > 0;
    }

    public function markPushed($store_id, $date, $lang)
    {
        Db::getInstance()->execute('UPDATE `' . _DB_PREFIX_ . self::TABLE . '` SET `pushed_at` = NOW() WHERE `id_store` = ' . (int)$store_id . ' AND `summary_date` = \'' . pSQL($date) . '\' AND `lang` = \'' . pSQL($lang) . '\'');
    }

    public function isPushed($store_id, $date, $lang)
    {
        $row = $this->getCached($store_id, $date, $lang);
        return $row && $row['pushed_at'];
    }
}
