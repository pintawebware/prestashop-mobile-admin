<?php
/**
 * Central token / permission / login-limit logic of the mobile API.
 * Contract: docs/mobile-auth-api.md - every refusal is HTTP 200 + status:false + error_code.
 * PHP 5.6 compatible on purpose (like the rest of the module).
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class ApimoduleAuth
{
    const TABLE = 'apimodule_user_token';
    const ATTEMPTS = 'apimodule_login_attempt';
    const ACCOUNT_LIMIT = 5;
    const IP_LIMIT = 20;
    const WINDOW = 900; // seconds
    const DEFAULT_TTL_DAYS = 30;
    const SCHEMA_VERSION = '5';
    const PAIRING = 'apimodule_pairing';
    const PAIR_TTL = 600; // seconds a pairing code lives
    const PAIR_IP_LIMIT = 10;
    const MAX_DEVICES = 10; // paired devices kept per employee

    // tab (legacy controller class) per area; 'view' for reads, 'edit' / 'add' for writes
    const TAB_ORDERS = 'AdminOrders';
    const TAB_PRODUCTS = 'AdminProducts';
    const TAB_CUSTOMERS = 'AdminCustomers';
    const TAB_STATS = 'AdminStats';

    public static function fail($code, $message, $extra = array())
    {
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        if (!headers_sent()) {
            header('Content-Type: application/json');
        }
        $body = array('version' => 2, 'status' => false, 'error_code' => $code, 'error' => $message);
        die(json_encode(array_merge($body, $extra)));
    }

    /** The object does not exist or belongs to a shop the employee does not manage. */
    public static function notFound($message = 'Not found.')
    {
        self::fail('not_found', $message);
    }

    public static function ensureSchema()
    {
        if (Configuration::get('APIMODULE_AUTH_SCHEMA') === self::SCHEMA_VERSION) {
            return true;
        }
        $db = Db::getInstance();
        $t = _DB_PREFIX_ . self::TABLE;
        $db->execute('CREATE TABLE IF NOT EXISTS `' . $t . '` (`id` int(11) NOT NULL AUTO_INCREMENT, `user_id` int(11) NOT NULL, `token` varchar(64) NOT NULL, PRIMARY KEY (`id`)) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8');
        $have = array();
        foreach ((array)$db->executeS('SHOW COLUMNS FROM `' . $t . '`') as $c) {
            $have[$c['Field']] = true;
        }
        if (!isset($have['created_at'])) {
            $db->execute('ALTER TABLE `' . $t . '` ADD COLUMN `created_at` DATETIME NULL');
        }
        if (!isset($have['last_used'])) {
            $db->execute('ALTER TABLE `' . $t . '` ADD COLUMN `last_used` DATETIME NULL');
        }
        if (!isset($have['pwd_hash'])) {
            $db->execute('ALTER TABLE `' . $t . '` ADD COLUMN `pwd_hash` CHAR(64) NULL');
        }
        if (!isset($have['device_name'])) {
            $db->execute('ALTER TABLE `' . $t . '` ADD COLUMN `device_name` VARCHAR(100) NULL');
        }
        if (!isset($have['login_slot'])) {
            $db->execute('ALTER TABLE `' . $t . '` ADD COLUMN `login_slot` TINYINT NULL');
        }
        // existing tokens keep working: their lifetime starts now. Password-login tokens carry login_slot = 1 (one per employee),
        // paired devices carry NULL (any number; MySQL unique keys allow repeated NULLs) and always a device_name.
        $db->execute('UPDATE `' . $t . '` SET `created_at` = NOW(), `last_used` = NOW() WHERE `created_at` IS NULL');
        $db->execute('UPDATE `' . $t . '` SET `login_slot` = 1 WHERE `device_name` IS NULL AND `login_slot` IS NULL');
        // tokens issued before 2.6.0 are bound to the current password now, not on their first use: otherwise a password change
        // made after the upgrade would not revoke a leaked token that had not been used yet. SHA2(..., 256) = pwdHash()
        $db->execute('UPDATE `' . $t . '` t JOIN `' . _DB_PREFIX_ . 'employee` e ON e.`id_employee` = t.`user_id` SET t.`pwd_hash` = SHA2(e.`passwd`, 256) WHERE t.`pwd_hash` IS NULL OR t.`pwd_hash` = \'\'');
        $idx = array();
        foreach ((array)$db->executeS('SHOW INDEX FROM `' . $t . '`') as $i) {
            $idx[$i['Key_name']] = true;
        }
        if (!isset($idx['user_slot'])) {
            // leftover duplicate login tokens of one user collapse to the newest
            $db->execute('DELETE `a` FROM `' . $t . '` `a` JOIN `' . $t . '` `b` ON (`a`.`user_id` = `b`.`user_id` AND `a`.`login_slot` = `b`.`login_slot` AND `a`.`id` < `b`.`id`)');
            $db->execute('ALTER TABLE `' . $t . '` ADD UNIQUE KEY `user_slot` (`user_id`, `login_slot`)');
        }
        if (isset($idx['user_id'])) { // the 2.6.0 one-token-per-employee key
            $db->execute('ALTER TABLE `' . $t . '` DROP INDEX `user_id`');
        }
        $db->execute('CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . self::PAIRING . '` (`id` int(11) NOT NULL AUTO_INCREMENT, `code_hash` CHAR(64) NOT NULL, `id_employee` int(11) NOT NULL, `device_name` VARCHAR(100) NULL, `pwd_hash` CHAR(64) NOT NULL, `created_at` int(11) NOT NULL, `expires_at` int(11) NOT NULL, `used_at` int(11) NOT NULL DEFAULT 0, PRIMARY KEY (`id`), UNIQUE KEY `code_hash` (`code_hash`)) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8');
        $db->execute('CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . self::ATTEMPTS . '` (`id` int(11) NOT NULL AUTO_INCREMENT, `scope` varchar(80) NOT NULL, `ts` int(11) NOT NULL, PRIMARY KEY (`id`), KEY `scope_ts` (`scope`, `ts`)) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8');
        Configuration::updateGlobalValue('APIMODULE_AUTH_SCHEMA', self::SCHEMA_VERSION);
        return true;
    }

    public static function ttlSeconds()
    {
        $d = (int)Configuration::get('APIMODULE_TOKEN_TTL_DAYS');
        return ($d >= 1 && $d <= 365 ? $d : self::DEFAULT_TTL_DAYS) * 86400;
    }

    public static function pwdHash($employee)
    {
        return hash('sha256', (string)$employee->passwd);
    }

    /** One token per employee; a still valid one is reused (several devices share it), an expired / stale one is replaced. */
    public static function issueToken($employee)
    {
        self::ensureSchema();
        $db = Db::getInstance();
        $t = _DB_PREFIX_ . self::TABLE;
        $uid = (int)$employee->id;
        $row = $db->getRow('SELECT * FROM `' . $t . '` WHERE `user_id` = ' . $uid . ' AND `login_slot` = 1');
        $hash = self::pwdHash($employee);
        if ($row && ($row['pwd_hash'] === $hash || (string)$row['pwd_hash'] === '') && $row['last_used'] && strtotime($row['last_used']) + self::ttlSeconds() > time()) {
            $db->execute('UPDATE `' . $t . '` SET `last_used` = NOW() WHERE `id` = ' . (int)$row['id']);
            return $row['token'];
        }
        $db->execute('DELETE FROM `' . $t . '` WHERE `user_id` = ' . $uid . ' AND `login_slot` = 1');
        $token = bin2hex(random_bytes(16));
        // UNIQUE(user_id, login_slot): of two racing logins one insert wins and both return the winner's token
        $db->execute('INSERT IGNORE INTO `' . $t . '` (`user_id`, `token`, `created_at`, `last_used`, `pwd_hash`, `login_slot`) VALUES (' . $uid . ', \'' . pSQL($token) . '\', NOW(), NOW(), \'' . pSQL($hash) . '\', 1)');
        return (string)$db->getValue('SELECT `token` FROM `' . $t . '` WHERE `user_id` = ' . $uid . ' AND `login_slot` = 1');
    }

    public static function revokeUser($idEmployee)
    {
        Db::getInstance()->execute('DELETE FROM `' . _DB_PREFIX_ . self::TABLE . '` WHERE `user_id` = ' . (int)$idEmployee);
    }

    /**
     * Validates the `token` parameter (POST preferred) and, when $tab is given, the employee's back-office right for it.
     * $right: view | add | edit | delete. Returns the Employee; any refusal ends the request with a JSON error.
     */
    public static function guard($tab = null, $right = 'view')
    {
        if (!Module::isEnabled('apimodule')) {
            self::fail('module_disabled', 'The module is switched off.');
        }
        self::ensureSchema();
        $given = Tools::getValue('token');
        if (!is_string($given) || trim($given) === '') {
            self::fail('unauthorized', 'You need to be logged!');
        }
        $given = trim($given);
        if (!preg_match('/^[0-9a-f]{32}$/D', $given)) { // every version issued 32 hex characters; anything else never reaches SQL
            self::fail('token_invalid', 'Your token is no longer relevant!');
        }
        $t = _DB_PREFIX_ . self::TABLE;
        $row = Db::getInstance()->getRow('SELECT * FROM `' . $t . '` WHERE `token` = \'' . pSQL($given) . '\'');
        if (!$row || !hash_equals((string)$row['token'], $given)) { // strict compare: DB collation would match 0e0 / case variants
            self::fail('token_invalid', 'Your token is no longer relevant!');
        }
        if (($row['last_used'] ? strtotime($row['last_used']) : time()) + self::ttlSeconds() < time()) {
            Db::getInstance()->execute('DELETE FROM `' . $t . '` WHERE `id` = ' . (int)$row['id']);
            self::fail('token_expired', 'Your token has expired, log in again.');
        }
        $employee = new Employee((int)$row['user_id']);
        if (Validate::isLoadedObject($employee) && (string)$row['pwd_hash'] === '') {
            // token issued before 2.6.0: bind it to the current password instead of logging every device out on upgrade
            Db::getInstance()->execute('UPDATE `' . $t . '` SET `pwd_hash` = \'' . pSQL(self::pwdHash($employee)) . '\' WHERE `id` = ' . (int)$row['id']);
            $row['pwd_hash'] = self::pwdHash($employee);
        }
        if (!Validate::isLoadedObject($employee) || !$employee->active || !hash_equals((string)$row['pwd_hash'], self::pwdHash($employee))) {
            self::revokeUser($row['user_id']); // disabled / deleted employee or changed password
            self::fail('token_revoked', 'Your token was revoked, log in again.');
        }
        if ($tab !== null && !self::can($employee, $tab, $right)) {
            self::fail('forbidden', 'Your employee profile has no permission for this action.');
        }
        Db::getInstance()->execute('UPDATE `' . $t . '` SET `last_used` = NOW() WHERE `id` = ' . (int)$row['id'] . ' AND `last_used` < DATE_SUB(NOW(), INTERVAL 1 MINUTE)');
        Context::getContext()->employee = $employee;
        return $employee;
    }

    public static function can($employee, $tabClass, $right)
    {
        if ((int)$employee->id_profile === (int)_PS_ADMIN_PROFILE_) {
            return true;
        }
        $idTab = (int)Tab::getIdFromClassName($tabClass);
        if (!$idTab) {
            return false;
        }
        $acc = Profile::getProfileAccess((int)$employee->id_profile, $idTab);
        return is_array($acc) && !empty($acc[$right]) && (string)$acc[$right] !== '0';
    }

    /** Shops the employee manages (all shops for a super admin). */
    public static function shopIds($employee)
    {
        if ((int)$employee->id_profile === (int)_PS_ADMIN_PROFILE_) {
            $ids = Shop::getShops(false, null, true);
        } else {
            $ids = $employee->getAssociatedShops();
        }
        $ids = array_map('intval', array_values((array)$ids));
        return $ids ? $ids : array(0);
    }

    /** `AND alias.id_shop IN (...)` for the employee's shops. */
    public static function shopSql($employee, $alias)
    {
        return ' AND `' . bqSQL($alias) . '`.`id_shop` IN (' . implode(',', self::shopIds($employee)) . ') ';
    }

    // ---- mobile pairing (QR) -----------------------------------------------

    private static function remoteIp()
    {
        return isset($_SERVER['REMOTE_ADDR']) ? (string)$_SERVER['REMOTE_ADDR'] : '';
    }

    private static function pairLog($msg)
    {
        PrestaShopLogger::addLog('Mobile pairing ' . $msg . ' ip=' . self::remoteIp(), 1, null, null, null, true);
    }

    /** An employee that may hold a token: active and managing a shop (same rule as login). */
    private static function mayConnect($employee)
    {
        return Validate::isLoadedObject($employee) && $employee->active && ((int)$employee->id_profile === (int)_PS_ADMIN_PROFILE_ || $employee->getAssociatedShops());
    }

    /** One-time code for $employee (the logged-in admin). Only its SHA-256 hash is stored. Returns the code, or false. */
    public static function createPairing($employee, $deviceName)
    {
        self::ensureSchema();
        if (!self::mayConnect($employee)) {
            return false;
        }
        $db = Db::getInstance();
        $t = _DB_PREFIX_ . self::PAIRING;
        $db->execute('DELETE FROM `' . $t . '` WHERE `expires_at` < ' . (time() - 86400));
        $code = strtoupper(bin2hex(random_bytes(10)));
        $db->execute('INSERT INTO `' . $t . '` (`code_hash`, `id_employee`, `device_name`, `pwd_hash`, `created_at`, `expires_at`) VALUES (\'' . pSQL(hash('sha256', $code)) . '\', ' . (int)$employee->id . ', ' . ($deviceName === '' ? 'NULL' : '\'' . pSQL($deviceName) . '\'') . ', \'' . pSQL(self::pwdHash($employee)) . '\', ' . time() . ', ' . (time() + self::PAIR_TTL) . ')');
        return $code;
    }

    /** `pair`: exchanges a code for a per-device token. Returns the response array; every refusal ends the request. */
    public static function pair($code, $device)
    {
        if (!Module::isEnabled('apimodule')) {
            self::fail('module_disabled', 'The module is switched off.');
        }
        self::ensureSchema();
        $db = Db::getInstance();
        // count this call first, then check the budget, so parallel calls cannot all pass before any is recorded
        $scope = 'pair:' . sha1(self::remoteIp());
        $db->execute('DELETE FROM `' . _DB_PREFIX_ . self::ATTEMPTS . '` WHERE `ts` < ' . (time() - self::WINDOW));
        $db->execute('INSERT INTO `' . _DB_PREFIX_ . self::ATTEMPTS . '` (`scope`, `ts`) VALUES (\'' . pSQL($scope) . '\', ' . time() . ')');
        $r = $db->getRow('SELECT COUNT(*) AS c, MIN(`ts`) AS first FROM `' . _DB_PREFIX_ . self::ATTEMPTS . '` WHERE `scope` = \'' . pSQL($scope) . '\'');
        if ((int)$r['c'] > self::PAIR_IP_LIMIT) {
            $retry = max(1, (int)$r['first'] + self::WINDOW - time());
            if (!headers_sent()) {
                header('Retry-After: ' . $retry);
            }
            self::fail('too_many_attempts', 'Too many attempts, try again later.', array('retry_after' => $retry));
        }

        $code = is_string($code) ? strtoupper(preg_replace('/\s+/', '', $code)) : '';
        $t = _DB_PREFIX_ . self::PAIRING;
        $row = preg_match('/^[0-9A-F]{20}$/', $code) ? $db->getRow('SELECT * FROM `' . $t . '` WHERE `code_hash` = \'' . pSQL(hash('sha256', $code)) . '\'') : false;
        if (!$row) {
            self::pairLog('refused: unknown code');
            self::fail('pairing_invalid', 'The pairing code is not valid.');
        }
        $employee = new Employee((int)$row['id_employee']);
        if ((int)$row['used_at'] > 0) {
            self::pairLog('refused: already used, employee ' . (int)$row['id_employee']);
            self::fail('pairing_used', 'The pairing code was already used.');
        }
        if ((int)$row['expires_at'] < time()) {
            self::pairLog('refused: expired, employee ' . (int)$row['id_employee']);
            self::fail('pairing_expired', 'The pairing code has expired.');
        }
        if (!self::mayConnect($employee) || !hash_equals((string)$row['pwd_hash'], self::pwdHash($employee))) {
            self::pairLog('refused: employee ' . (int)$row['id_employee'] . ' is gone, disabled or changed the password');
            self::fail('pairing_invalid', 'The pairing code is not valid.');
        }
        // single winner of parallel exchanges: only one UPDATE can flip used_at from 0
        $db->execute('UPDATE `' . $t . '` SET `used_at` = ' . time() . ' WHERE `id` = ' . (int)$row['id'] . ' AND `used_at` = 0 AND `expires_at` >= ' . time());
        if ((int)$db->Affected_Rows() !== 1) {
            self::pairLog('refused: lost the race, employee ' . (int)$row['id_employee']);
            self::fail('pairing_used', 'The pairing code was already used.');
        }

        $name = trim(is_string($device) ? $device : '');
        if ($name === '') {
            $name = (string)$row['device_name'] !== '' ? (string)$row['device_name'] : 'Mobile app';
        }
        $name = preg_replace('/[\x{10000}-\x{10FFFF}]/u', '', preg_replace('/[\x00-\x1f\x7f]+/', ' ', $name)); // no 4-byte characters: legacy utf8 columns reject them
        $name = trim(Tools::substr((string)$name, 0, 100));
        if ($name === '') {
            $name = 'Mobile app';
        }
        $token = bin2hex(random_bytes(16));
        $tt = _DB_PREFIX_ . self::TABLE;
        $uid = (int)$employee->id;
        if (!$db->execute('INSERT INTO `' . $tt . '` (`user_id`, `token`, `created_at`, `last_used`, `pwd_hash`, `device_name`, `login_slot`) VALUES (' . $uid . ', \'' . pSQL($token) . '\', NOW(), NOW(), \'' . pSQL(self::pwdHash($employee)) . '\', \'' . pSQL($name) . '\', NULL)')) {
            $db->execute('UPDATE `' . $t . '` SET `used_at` = 0 WHERE `id` = ' . (int)$row['id']); // no token was stored: the code stays usable
            self::pairLog('failed: could not store the token, employee ' . $uid);
            self::fail('server_error', 'Could not store the token, try again.');
        }
        $db->execute('DELETE FROM `' . $tt . '` WHERE `user_id` = ' . $uid . ' AND `login_slot` IS NULL AND `id` NOT IN (SELECT `id` FROM (SELECT `id` FROM `' . $tt . '` WHERE `user_id` = ' . $uid . ' AND `login_slot` IS NULL ORDER BY `id` DESC LIMIT ' . self::MAX_DEVICES . ') `k`)');
        self::pairLog('ok: employee ' . $uid . ', device "' . $name . '"');
        return array('token' => $token, 'expires_in' => self::ttlSeconds());
    }

    /** Paired devices the employee may see: a super admin sees all, anyone else their own. */
    public static function connections($employee)
    {
        self::ensureSchema();
        $own = (int)$employee->id_profile === (int)_PS_ADMIN_PROFILE_ ? '' : ' AND t.`user_id` = ' . (int)$employee->id;
        return (array)Db::getInstance()->executeS('SELECT t.`id`, t.`device_name`, t.`created_at`, t.`last_used`, e.`firstname`, e.`lastname`, e.`email` FROM `' . _DB_PREFIX_ . self::TABLE . '` t JOIN `' . _DB_PREFIX_ . 'employee` e ON e.`id_employee` = t.`user_id` WHERE t.`login_slot` IS NULL' . $own . ' ORDER BY t.`id` DESC');
    }

    /** Deletes one paired device's token (login tokens are never touched). True when something was removed. */
    public static function revokeConnection($employee, $id)
    {
        foreach (self::connections($employee) as $c) {
            if ((int)$c['id'] === (int)$id) {
                Db::getInstance()->execute('DELETE FROM `' . _DB_PREFIX_ . self::TABLE . '` WHERE `id` = ' . (int)$id . ' AND `login_slot` IS NULL');
                return true;
            }
        }
        return false;
    }

    // ---- login attempt limit ---------------------------------------------

    private static function scopes($email)
    {
        // the DB collation decides which spellings of an e-mail are one account (accents, case): key on the employee id
        $id = Db::getInstance()->getValue('SELECT `id_employee` FROM `' . _DB_PREFIX_ . 'employee` WHERE `email` = \'' . pSQL(trim($email)) . '\'');
        $acc = $id ? 'acc:id' . (int)$id : 'acc:' . sha1(Tools::strtolower(trim($email)));
        // REMOTE_ADDR, not Tools::getRemoteAddr(): X-Forwarded-For is client-controlled
        $ip = isset($_SERVER['REMOTE_ADDR']) ? (string)$_SERVER['REMOTE_ADDR'] : '';
        return array($acc, 'ip:' . sha1($ip));
    }

    /**
     * Counts this attempt first, then checks the budget (counting it), so parallel requests cannot all pass the check
     * before any is recorded. Returns the scopes to clear after a success. Ends the request with too_many_attempts.
     */
    public static function startLoginAttempt($email)
    {
        self::ensureSchema();
        $db = Db::getInstance();
        $scopes = self::scopes($email);
        $db->execute('DELETE FROM `' . _DB_PREFIX_ . self::ATTEMPTS . '` WHERE `ts` < ' . (time() - self::WINDOW));
        foreach ($scopes as $scope) {
            $db->execute('INSERT INTO `' . _DB_PREFIX_ . self::ATTEMPTS . '` (`scope`, `ts`) VALUES (\'' . pSQL($scope) . '\', ' . time() . ')');
        }
        $limits = array(self::ACCOUNT_LIMIT, self::IP_LIMIT);
        foreach ($scopes as $i => $scope) {
            $r = $db->getRow('SELECT COUNT(*) AS c, MIN(`ts`) AS first FROM `' . _DB_PREFIX_ . self::ATTEMPTS . '` WHERE `scope` = \'' . pSQL($scope) . '\'');
            if ((int)$r['c'] > $limits[$i]) {
                $retry = max(1, (int)$r['first'] + self::WINDOW - time());
                if (!headers_sent()) {
                    header('Retry-After: ' . $retry);
                }
                self::fail('too_many_attempts', 'Too many failed login attempts, try again later.', array('retry_after' => $retry));
            }
        }
        return $scopes;
    }

    /** A successful login gives the account its budget back and the IP the attempt it spent. */
    public static function loginSucceeded($scopes)
    {
        $db = Db::getInstance();
        $db->execute('DELETE FROM `' . _DB_PREFIX_ . self::ATTEMPTS . '` WHERE `scope` = \'' . pSQL($scopes[0]) . '\'');
        $db->execute('DELETE FROM `' . _DB_PREFIX_ . self::ATTEMPTS . '` WHERE `scope` = \'' . pSQL($scopes[1]) . '\' ORDER BY `id` DESC LIMIT 1');
    }
}
