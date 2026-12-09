<?php
/**
 * Scan lookup: find products / combinations / orders by a scanned or typed code. Contract: docs/mobile-scan-api.md
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class ApimoduleScan
{
    const MAX_ITEMS = 20;
    const TYPES = array('auto', 'sku', 'ean', 'upc', 'isbn', 'order');

    // ---- code parsing ---------------------------------------------------

    public static function validCode($code)
    {
        return preg_match('/^[\p{L}\p{N} ._\/#:+-]{1,64}$/u', $code) === 1; // 64 characters, not bytes
    }

    /** Barcode check digit (EAN-8 / UPC-A / EAN-13 / GTIN-14): weights 3,1,3,... from the digit left of the check digit. */
    public static function gtinOk($d)
    {
        $sum = 0;
        for ($i = strlen($d) - 2, $w = 3; $i >= 0; $i--, $w = 4 - $w) {
            $sum += $w * (int)$d[$i];
        }
        return (10 - $sum % 10) % 10 === (int)substr($d, -1);
    }

    private static function isbn10Check($nine)
    {
        $sum = 0;
        for ($i = 0; $i < 9; $i++) {
            $sum += (10 - $i) * (int)$nine[$i];
        }
        $c = (11 - $sum % 11) % 11;
        return $c === 10 ? 'X' : (string)$c;
    }

    private static function isbn13From10($d)
    {
        $d = '978' . substr($d, 0, 9);
        $sum = 0;
        for ($i = 0; $i < 12; $i++) {
            $sum += (int)$d[$i] * ($i % 2 ? 3 : 1);
        }
        return $d . (10 - $sum % 10) % 10;
    }

    /** Hyphens / spaces dropped, X upper-cased; '' unless 8..14 digits or an ISBN-10 shape. */
    public static function barcode($code)
    {
        $n = strtoupper(str_replace(array('-', ' '), '', $code));
        return preg_match('/^(\d{8,14}|\d{9}[\dX])$/', $n) ? $n : '';
    }

    /** Is $n (from barcode()) a valid code of $type: ean 8/12/13, upc 12, isbn 10/13 (978/979). */
    public static function validFor($type, $n)
    {
        $len = strlen($n);
        if ($type === 'upc') {
            return $len === 12 && self::gtinOk($n);
        }
        if ($type === 'ean') {
            return in_array($len, array(8, 12, 13), true) && self::gtinOk($n);
        }
        if ($type === 'isbn') {
            if ($len === 10) {
                return self::isbn10Check(substr($n, 0, 9)) === $n[9];
            }
            return $len === 13 && preg_match('/^97[89]/', $n) && self::gtinOk($n);
        }
        return false;
    }

    /** Equivalent stored spellings: UPC-A 12 = EAN-13 with a leading 0 = GTIN-14, ISBN-10 = ISBN-13. */
    public static function forms($n)
    {
        $forms = array($n);
        if (strlen($n) === 10) {
            $forms[] = self::isbn13From10($n);
        } else {
            $s = ltrim($n, '0');
            foreach (array(12, 13, 14) as $len) {
                if ($s !== '' && strlen($s) <= $len) {
                    $forms[] = str_pad($s, $len, '0', STR_PAD_LEFT);
                }
            }
            $g13 = strlen($n) === 14 && $n[0] === '0' ? substr($n, 1) : $n;
            if (strlen($g13) === 13 && strpos($g13, '978') === 0) {
                $nine = substr($g13, 3, 9);
                $forms[] = $nine . self::isbn10Check($nine);
            }
        }
        return array_values(array_unique($forms));
    }

    /** One optional leading '#'. */
    public static function stripHash($code)
    {
        return $code !== '' && $code[0] === '#' ? substr($code, 1) : $code;
    }

    // ---- product lookup -------------------------------------------------

    /**
     * Rows [id_product, id_product_attribute, match, matched_by] for products / combinations in $shops whose column
     * satisfies $cond (a ready SQL fragment over alias `x`). Product-level rows first, then combinations.
     */
    private static function find($shops, $cond, $match, $by)
    {
        $db = Db::getInstance();
        $in = implode(',', array_map('intval', $shops));
        $out = array();
        $p = $db->executeS('SELECT x.`id_product` FROM `' . _DB_PREFIX_ . 'product` x WHERE (' . str_replace('{c}', 'x', $cond) . ')
            AND EXISTS (SELECT 1 FROM `' . _DB_PREFIX_ . 'product_shop` s WHERE s.`id_product` = x.`id_product` AND s.`id_shop` IN (' . $in . ')) ORDER BY x.`id_product` LIMIT ' . self::MAX_ITEMS);
        foreach ((array)$p as $r) {
            $out[] = array((int)$r['id_product'], 0, $match, $by);
        }
        $c = $db->executeS('SELECT x.`id_product`, x.`id_product_attribute` FROM `' . _DB_PREFIX_ . 'product_attribute` x WHERE (' . str_replace('{c}', 'x', $cond) . ')
            AND EXISTS (SELECT 1 FROM `' . _DB_PREFIX_ . 'product_shop` s WHERE s.`id_product` = x.`id_product` AND s.`id_shop` IN (' . $in . '))
            AND EXISTS (SELECT 1 FROM `' . _DB_PREFIX_ . 'product_attribute_shop` pas WHERE pas.`id_product_attribute` = x.`id_product_attribute` AND pas.`id_shop` IN (' . $in . ')) ORDER BY x.`id_product`, x.`id_product_attribute` LIMIT ' . self::MAX_ITEMS);
        foreach ((array)$c as $r) {
            $out[] = array((int)$r['id_product'], (int)$r['id_product_attribute'], $match, $by);
        }
        return $out;
    }

    private static function likeEscape($s)
    {
        return str_replace(array('\\', '%', '_'), array('\\\\', '\\%', '\\_'), $s);
    }

    // ponytail: UPPER(REPLACE(..)) cannot use an index, so a barcode scan is a table scan; fine to ~10^5 products, add a normalised column beyond
    private static function normCol($col)
    {
        return "UPPER(REPLACE(REPLACE({c}.`" . bqSQL($col) . "`, '-', ''), ' ', ''))";
    }

    /** Exact SKU (reference) matches, then manufacturer part numbers. */
    private static function skuExact($shops, $code)
    {
        return array_merge(
            self::find($shops, "{c}.`reference` = '" . pSQL($code) . "'", 'exact', 'sku'),
            self::find($shops, "{c}.`mpn` = '" . pSQL($code) . "'", 'exact', 'mpn')
        );
    }

    private static function barcodeExact($shops, $n)
    {
        $list = "'" . implode("','", array_map('pSQL', self::forms($n))) . "'";
        $out = array();
        foreach (array('ean13' => 'ean', 'upc' => 'upc', 'isbn' => 'isbn') as $col => $by) {
            $out = array_merge($out, self::find($shops, self::normCol($col) . ' IN (' . $list . ')', 'exact', $by));
        }
        return $out;
    }

    private static function skuPrefix($shops, $code)
    {
        if (strlen($code) < 3) { // a shorter prefix would list the catalogue
            return array();
        }
        return self::find($shops, "{c}.`reference` LIKE '" . pSQL(self::likeEscape($code)) . "%'", 'prefix', 'sku');
    }

    private static function productItem($hit, $idShops, $idLang)
    {
        $db = Db::getInstance();
        list($idProduct, $idAttr, $match, $by) = $hit;
        $in = implode(',', array_map('intval', $idShops));
        $r = $db->getRow('SELECT p.*, ps.`id_shop` AS shop_id, ps.`active` AS shop_active, ps.`visibility` AS shop_visibility, ps.`price` AS shop_price
            FROM `' . _DB_PREFIX_ . 'product` p JOIN `' . _DB_PREFIX_ . 'product_shop` ps ON ps.`id_product` = p.`id_product` AND ps.`id_shop` IN (' . $in . ')
            WHERE p.`id_product` = ' . (int)$idProduct . ' ORDER BY ps.`id_shop`');
        if (!$r) {
            return null;
        }
        $sku = (string)$r['reference'];
        $price = (float)$r['shop_price'];
        if ($idAttr) {
            $a = $db->getRow('SELECT pa.`reference`, pas.`price` FROM `' . _DB_PREFIX_ . 'product_attribute` pa
                LEFT JOIN `' . _DB_PREFIX_ . 'product_attribute_shop` pas ON pas.`id_product_attribute` = pa.`id_product_attribute` AND pas.`id_shop` = ' . (int)$r['shop_id'] . '
                WHERE pa.`id_product_attribute` = ' . (int)$idAttr);
            if ($a) {
                $sku = (string)$a['reference'] !== '' ? (string)$a['reference'] : $sku;
                $price += (float)$a['price'];
            }
        }
        $status = !$r['shop_active'] ? 'D' : ($r['shop_visibility'] === 'none' ? 'H' : 'A');
        return array(
            'type' => 'product',
            'match' => $match,
            'matched_by' => $by,
            'product_id' => (int)$idProduct,
            'product_attribute_id' => (int)$idAttr,
            'name' => ApimoduleLowStock::itemName($idProduct, $idAttr, $r['shop_id'], $idLang),
            'sku' => $sku,
            'product_type' => isset($r['product_type']) ? (string)$r['product_type'] : '',
            'status' => $status,
            'stock' => (int)StockAvailable::getQuantityAvailableByProduct((int)$idProduct, (int)$idAttr, (int)$r['shop_id']),
            'tracked' => (bool)Configuration::get('PS_STOCK_MANAGEMENT', null, null, (int)$r['shop_id']),
            'price' => number_format($price, 2, '.', ''),
            'currency_code' => (string)$db->getValue('SELECT `iso_code` FROM `' . _DB_PREFIX_ . 'currency` WHERE `id_currency` = ' . (int)Configuration::get('PS_CURRENCY_DEFAULT', null, null, (int)$r['shop_id'])),
            'shop_id' => (int)$r['shop_id'],
            'company_id' => 0,
            'parent_product_id' => 0,
            'link' => array('type' => 'product', 'id' => (int)$idProduct),
        );
    }

    // ---- order lookup ---------------------------------------------------

    /** Orders of $shops whose id is the number in $code or whose reference equals it. */
    private static function orders($shops, $code, $idLang)
    {
        $c = self::stripHash($code);
        $conds = array();
        if (preg_match('/^\d{1,8}$/', $c)) {
            $conds[] = 'o.`id_order` = ' . (int)$c;
        }
        if (preg_match('/^[A-Za-z0-9]{1,9}$/', $c)) {
            $conds[] = "o.`reference` = '" . pSQL($c) . "'";
        }
        if (!$conds) {
            return array();
        }
        $rows = Db::getInstance()->executeS('SELECT o.`id_order`, o.`reference`, o.`id_shop`, o.`total_paid_tax_incl`, o.`date_add`, o.`current_state`, o.`id_currency`,
                CONCAT(c.`firstname`, \' \', c.`lastname`) AS customer, osl.`name` AS state_name, cu.`iso_code`
            FROM `' . _DB_PREFIX_ . 'orders` o
            LEFT JOIN `' . _DB_PREFIX_ . 'customer` c ON c.`id_customer` = o.`id_customer`
            LEFT JOIN `' . _DB_PREFIX_ . 'order_state_lang` osl ON osl.`id_order_state` = o.`current_state` AND osl.`id_lang` = ' . (int)$idLang . '
            LEFT JOIN `' . _DB_PREFIX_ . 'currency` cu ON cu.`id_currency` = o.`id_currency`
            WHERE (' . implode(' OR ', $conds) . ') AND o.`id_shop` IN (' . implode(',', array_map('intval', $shops)) . ')
            ORDER BY o.`id_order` LIMIT ' . self::MAX_ITEMS);
        $out = array();
        foreach ((array)$rows as $r) {
            $out[] = array(
                'type' => 'order',
                'match' => 'exact',
                'matched_by' => preg_match('/^\d{1,8}$/', $c) && (int)$c === (int)$r['id_order'] ? 'order' : 'order_reference',
                'order_id' => (int)$r['id_order'],
                'order_number' => (string)$r['reference'],
                'status' => (string)$r['state_name'],
                'status_code' => (string)(int)$r['current_state'],
                'total' => number_format((float)$r['total_paid_tax_incl'], 2, '.', ''),
                'currency_code' => (string)$r['iso_code'],
                'customer' => trim((string)$r['customer']),
                'date_added' => (string)$r['date_add'],
                'shop_id' => (int)$r['id_shop'],
                'company_id' => 0,
                'link' => array('type' => 'order', 'id' => (int)$r['id_order']),
            );
        }
        return $out;
    }

    // ---- entry point ----------------------------------------------------

    /**
     * @param string $code  validated (validCode)
     * @param string $type  one of TYPES; ean / upc / isbn already validated by the caller
     * @return array items, at most MAX_ITEMS: exact products (SKU, barcode), exact orders, then SKU prefix matches
     */
    public static function lookup($shops, $code, $type, $canProducts, $canOrders, $idLang)
    {
        $hits = array();
        $orders = array();
        $n = self::barcode($code);
        $isNum = preg_match('/^\d{1,8}$/', self::stripHash($code)) === 1;
        $prefix = array();
        if ($canProducts) {
            if ($type === 'auto' || $type === 'sku') {
                $hits = self::skuExact($shops, $code);
            }
            if ($n !== '' && ($type === 'auto' || $type === 'ean' || $type === 'upc' || $type === 'isbn')) {
                $hits = array_merge($hits, self::barcodeExact($shops, $n));
            }
            if ($type === 'auto' || $type === 'sku') {
                $prefix = self::skuPrefix($shops, $code);
            }
        }
        if ($canOrders && ($type === 'order' || ($type === 'auto' && ($isNum || preg_match('/^#?[A-Za-z0-9]{1,9}$/', $code))))) {
            $orders = self::orders($shops, $code, $idLang);
        }
        $items = array();
        $seen = array();
        foreach (array_merge($hits, array('orders'), $prefix) as $h) {
            if ($h === 'orders') {
                $items = array_merge($items, $orders);
                continue;
            }
            $key = $h[0] . ':' . $h[1];
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            if (count($items) >= self::MAX_ITEMS) {
                break;
            }
            $item = self::productItem($h, $shops, $idLang);
            if ($item) {
                $items[] = $item;
            }
        }
        return array_slice($items, 0, self::MAX_ITEMS);
    }
}
