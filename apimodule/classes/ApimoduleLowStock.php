<?php
/**
 * Low stock list + push. Contract: docs/mobile-low-stock-api.md
 *
 * An item is one stock_available row that is a sellable unit: a combination (id_product_attribute > 0) or a product without
 * combinations. The product-level row of a product with combinations is only the sum and is never listed.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class ApimoduleLowStock
{
    const TABLE = 'apimodule_low_stock';
    const MAX_PUSH = 5; // pushes per hook-triggering request; the rest stay flagged without a push

    public static $keys = array('LOWSTOCK_STATUS', 'LOWSTOCK_THRESHOLD');

    public static function enabled()
    {
        return (string)Configuration::getGlobalValue('APIMODULE_LOWSTOCK_STATUS') === '1';
    }

    public static function threshold()
    {
        $v = Configuration::getGlobalValue('APIMODULE_LOWSTOCK_THRESHOLD');
        return $v === false || $v === '' ? 3 : max(0, (int)$v);
    }

    public static function ensureTable()
    {
        return Db::getInstance()->execute('CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . self::TABLE . '` (
            `id_stock_available` INT(11) UNSIGNED NOT NULL,
            `date_add` DATETIME NOT NULL,
            PRIMARY KEY (`id_stock_available`)
        ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4');
    }

    public static function ensureSettings()
    {
        foreach (array('LOWSTOCK_STATUS' => '0', 'LOWSTOCK_THRESHOLD' => '3') as $k => $v) {
            if (Configuration::getGlobalValue('APIMODULE_' . $k) === false) {
                Configuration::updateGlobalValue('APIMODULE_' . $k, $v);
            }
        }
        return true;
    }

    public static function deleteSettings()
    {
        foreach (self::$keys as $k) {
            Configuration::deleteByName('APIMODULE_' . $k);
        }
        return true;
    }

    /**
     * FROM / WHERE of the item set for the given shops (ids already cast). A shop in a shop group that shares stock reads the
     * group's row (id_shop 0); GROUP BY keeps one item per stock row when several shops of that group are in scope.
     */
    private static function itemsSql($shops, $threshold)
    {
        $in = implode(',', array_map('intval', $shops));
        return 'FROM `' . _DB_PREFIX_ . 'product_shop` psh
            JOIN `' . _DB_PREFIX_ . 'shop` s ON s.`id_shop` = psh.`id_shop`
            JOIN `' . _DB_PREFIX_ . 'shop_group` sg ON sg.`id_shop_group` = s.`id_shop_group`
            JOIN `' . _DB_PREFIX_ . 'stock_available` sa ON sa.`id_product` = psh.`id_product`
                AND ((sg.`share_stock` = 1 AND sa.`id_shop` = 0 AND sa.`id_shop_group` = s.`id_shop_group`)
                  OR (sg.`share_stock` = 0 AND sa.`id_shop` = psh.`id_shop`))
            WHERE psh.`id_shop` IN (' . $in . ') AND psh.`active` = 1 AND sa.`quantity` <= ' . (int)$threshold . '
              AND (
                (sa.`id_product_attribute` > 0 AND EXISTS (SELECT 1 FROM `' . _DB_PREFIX_ . 'product_attribute_shop` pas
                    WHERE pas.`id_product_attribute` = sa.`id_product_attribute` AND pas.`id_shop` = psh.`id_shop`))
                OR (sa.`id_product_attribute` = 0 AND NOT EXISTS (SELECT 1 FROM `' . _DB_PREFIX_ . 'product_attribute_shop` pas2
                    WHERE pas2.`id_product` = sa.`id_product` AND pas2.`id_shop` = psh.`id_shop`))
              )';
    }

    /** @return array(total, rows) for the shops; rows sorted by quantity, then product, combination, shop. */
    public static function listItems($shops, $threshold, $sort, $page, $limit)
    {
        $from = self::itemsSql($shops, $threshold);
        $total = (int)Db::getInstance()->getValue('SELECT COUNT(*) FROM (SELECT sa.`id_stock_available` ' . $from . ' GROUP BY sa.`id_stock_available`) t');
        $dir = $sort === 'desc' ? 'DESC' : 'ASC';
        $rows = Db::getInstance()->executeS('SELECT sa.`id_stock_available`, sa.`id_product`, sa.`id_product_attribute`, sa.`quantity`, MIN(psh.`id_shop`) AS shop_id '
            . $from . ' GROUP BY sa.`id_stock_available`, sa.`id_product`, sa.`id_product_attribute`, sa.`quantity`
            ORDER BY sa.`quantity` ' . $dir . ', sa.`id_product` ASC, sa.`id_product_attribute` ASC, shop_id ASC
            LIMIT ' . (int)(($page - 1) * $limit) . ', ' . (int)$limit);
        return array($total, is_array($rows) ? $rows : array());
    }

    /** "<product> : <attr group> - <value>, ..." as PrestaShop shows it, read for $idShop (falls back to any shop's translation). */
    public static function itemName($idProduct, $idAttr, $idShop, $idLang)
    {
        $db = Db::getInstance();
        $name = (string)$db->getValue('SELECT `name` FROM `' . _DB_PREFIX_ . 'product_lang` WHERE `id_product` = ' . (int)$idProduct . ' AND `id_lang` = ' . (int)$idLang . '
            ORDER BY (`id_shop` = ' . (int)$idShop . ') DESC, `id_shop` ASC');
        if ($name !== '' && $idAttr) {
            $attrs = $db->executeS('SELECT agl.`name` AS g, al.`name` AS v FROM `' . _DB_PREFIX_ . 'product_attribute_combination` pac
                JOIN `' . _DB_PREFIX_ . 'attribute` a ON a.`id_attribute` = pac.`id_attribute`
                JOIN `' . _DB_PREFIX_ . 'attribute_lang` al ON al.`id_attribute` = a.`id_attribute` AND al.`id_lang` = ' . (int)$idLang . '
                JOIN `' . _DB_PREFIX_ . 'attribute_group_lang` agl ON agl.`id_attribute_group` = a.`id_attribute_group` AND agl.`id_lang` = ' . (int)$idLang . '
                WHERE pac.`id_product_attribute` = ' . (int)$idAttr . ' ORDER BY a.`id_attribute_group`');
            $parts = array();
            foreach ((array)$attrs as $r) {
                $parts[] = $r['g'] . ' - ' . $r['v'];
            }
            if ($parts) {
                $name .= ' : ' . implode(', ', $parts);
            }
        }
        return $name;
    }

    /** Item payload (list row and push) for a product/combination as seen from $idShop. */
    public static function describe($idProduct, $idAttr, $quantity, $idShop, $idLang, $threshold)
    {
        $name = self::itemName($idProduct, $idAttr, $idShop, $idLang);
        $sku = '';
        if ($idAttr) {
            $sku = (string)Db::getInstance()->getValue('SELECT `reference` FROM `' . _DB_PREFIX_ . 'product_attribute` WHERE `id_product_attribute` = ' . (int)$idAttr);
        }
        if ($sku === '') {
            $sku = (string)Db::getInstance()->getValue('SELECT `reference` FROM `' . _DB_PREFIX_ . 'product` WHERE `id_product` = ' . (int)$idProduct);
        }
        return array(
            'product_id' => (int)$idProduct,
            'product_attribute_id' => (int)$idAttr,
            'name' => $name !== '' ? $name : ($sku !== '' ? $sku : '#' . (int)$idProduct), // no translation in this language

            'sku' => $sku,
            'quantity' => (int)$quantity,
            'threshold' => (int)$threshold,
            'shop_id' => (int)$idShop,
            'company_id' => 0,
            'parent_product_id' => 0,
            'link' => array('type' => 'product', 'id' => (int)$idProduct),
        );
    }

    /**
     * Hook actionUpdateQuantity. Claims the flag row (INSERT IGNORE: concurrent requests cannot both push) when the item is at
     * or below the threshold, clears it when it is above (or no longer an item). Never throws, never prints.
     */
    public static function onQuantity($module, $params)
    {
        if (!self::enabled()) {
            return;
        }
        ob_start();
        try {
            $idProduct = (int)(isset($params['id_product']) ? $params['id_product'] : 0);
            $idAttr = (int)(isset($params['id_product_attribute']) ? $params['id_product_attribute'] : 0);
            $idShop = isset($params['id_shop']) && $params['id_shop'] ? (int)$params['id_shop'] : null;
            if (!$idProduct || !Configuration::get('PS_STOCK_MANAGEMENT')) {
                return;
            }
            $sid = (int)StockAvailable::getStockAvailableIdByProductId($idProduct, $idAttr, $idShop);
            if (!$sid) {
                return;
            }
            $t = _DB_PREFIX_ . self::TABLE;
            $sa = _DB_PREFIX_ . 'stock_available';
            $threshold = self::threshold();
            $db = Db::getInstance();
            $shop = $idShop ?: (int)Context::getContext()->shop->id;
            if (!self::isItem($idProduct, $idAttr, $shop)) {
                $db->execute('DELETE FROM `' . $t . '` WHERE `id_stock_available` = ' . $sid);
                return;
            }
            // the comparison runs inside the statement, so a concurrent restock cannot be overwritten by a stale read
            $db->execute('DELETE f FROM `' . $t . '` f JOIN `' . $sa . '` sa ON sa.`id_stock_available` = f.`id_stock_available`
                WHERE f.`id_stock_available` = ' . $sid . ' AND sa.`quantity` > ' . (int)$threshold);
            $db->execute('INSERT IGNORE INTO `' . $t . '` (`id_stock_available`, `date_add`)
                SELECT `id_stock_available`, NOW() FROM `' . $sa . '` WHERE `id_stock_available` = ' . $sid . ' AND `quantity` <= ' . (int)$threshold);
            if ($db->Affected_Rows() < 1 || self::$pushed >= self::MAX_PUSH) {
                return;
            }
            $row = $db->getRow('SELECT `quantity` FROM `' . $sa . '` WHERE `id_stock_available` = ' . $sid);
            self::$pushed++;
            $lang = (int)Configuration::get('PS_LANG_DEFAULT');
            $data = self::describe($idProduct, $idAttr, (int)$row['quantity'], $shop, $lang, $threshold);
            $data['site_url'] = $module->pushSiteUrl();
            self::queue($module, array(
                'action' => 'low_stock',
                'body' => 'Low stock: ' . $data['name'] . ' - ' . $data['quantity'] . ' left',
                'data' => $data,
            ));
        } catch (Throwable $e) {
            PrestaShopLogger::addLog('apimodule low stock: ' . get_class($e) . ': ' . $e->getMessage(), 3);
        } finally {
            @ob_end_clean();
        }
    }

    private static $pushed = 0;
    private static $queue = array();

    /**
     * Pushes go out when the request ends (an order / product save is complete by then); each push makes several
     * calls to the push service, so the whole batch stops after SEND_BUDGET seconds.
     */
    private static function queue($module, $msg)
    {
        if (!self::$queue) {
            register_shutdown_function(array(__CLASS__, 'flush'), $module);
        }
        self::$queue[] = $msg;
    }

    const SEND_BUDGET = 20;

    public static function flush($module)
    {
        $start = time();
        ob_start();
        try {
            foreach (self::$queue as $msg) {
                if (time() - $start > self::SEND_BUDGET) {
                    break;
                }
                $module->sendNotifications($msg);
            }
        } catch (Throwable $e) {
            PrestaShopLogger::addLog('apimodule low stock push: ' . get_class($e) . ': ' . $e->getMessage(), 3);
        }
        self::$queue = array();
        @ob_end_clean();
    }

    /** A sellable unit of a product active in a shop that reads this stock: the combination exists, or the product has no combinations. */
    private static function isItem($idProduct, $idAttr, $idShop)
    {
        $db = Db::getInstance();
        $shops = array((int)$idShop);
        if ($db->getValue('SELECT sg.`share_stock` FROM `' . _DB_PREFIX_ . 'shop` s JOIN `' . _DB_PREFIX_ . 'shop_group` sg ON sg.`id_shop_group` = s.`id_shop_group` WHERE s.`id_shop` = ' . (int)$idShop)) {
            $shops = array_map('intval', array_column((array)$db->executeS('SELECT s2.`id_shop` FROM `' . _DB_PREFIX_ . 'shop` s JOIN `' . _DB_PREFIX_ . 'shop` s2 ON s2.`id_shop_group` = s.`id_shop_group` WHERE s.`id_shop` = ' . (int)$idShop), 'id_shop'));
        }
        $in = implode(',', $shops);
        if (!$db->getValue('SELECT 1 FROM `' . _DB_PREFIX_ . 'product_shop` WHERE `id_product` = ' . (int)$idProduct . ' AND `id_shop` IN (' . $in . ') AND `active` = 1')) {
            return false;
        }
        if ($idAttr > 0) {
            return (bool)$db->getValue('SELECT 1 FROM `' . _DB_PREFIX_ . 'product_attribute_shop` WHERE `id_product_attribute` = ' . (int)$idAttr . ' AND `id_shop` IN (' . $in . ')');
        }
        return !$db->getValue('SELECT 1 FROM `' . _DB_PREFIX_ . 'product_attribute_shop` WHERE `id_product` = ' . (int)$idProduct . ' AND `id_shop` IN (' . $in . ')');
    }
}
