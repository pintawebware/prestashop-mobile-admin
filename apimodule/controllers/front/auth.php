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

/**
 * @since 1.5.0
 */
require_once _PS_MODULE_DIR_ . 'apimodule/classes/ApimoduleAuth.php';

class ApimoduleAuthModuleFrontController extends ModuleFrontController
{
    public $ssl = true;
    public $display_column_left = false;
    public $header = false;
    public $errors = '';
    public $API_VERSION = 2.0;
    public $return = [];

    /**
     * @see FrontController::initContent()
     */
    public function initContent()
    {
        if (Tools::getValue('action') === 'login') {
            $this->login();
        }
        if (Tools::getValue('action') === 'pair') {
            $this->pair();
        }
        ApimoduleAuth::fail('unknown_action', 'No action');
    }

    /** Exchanges the one-time code from the QR for a per-device token. Contract: docs/mobile-pairing-api.md */
    public function pair()
    {
        // POST only: a code in a query string ends up in access logs
        $res = ApimoduleAuth::pair(isset($_POST['code']) ? $_POST['code'] : '', isset($_POST['device_name']) ? $_POST['device_name'] : '');
        header('Content-Type: application/json');
        die(json_encode(array('status' => true, 'version' => $this->API_VERSION, 'response' => $res)));
    }

    /**
     *
     * @api {post} /index.php?action=login&fc=module&module=apimodule&controller=auth  Login
     * @apiName Login
     * @apiGroup Auth
     *
     * @apiParam {String} email User unique email.
     * @apiParam {Number} password User's  password.
     * @apiParam {String} device_token User's device's token for firebase notifications.
     * @apiParam {String} device_name User's device's name.
     * @apiParam {String} os_type android|ios
     *
     * @apiSuccess {Array[]}   response                           Array with content response.
     * @apiSuccess {Number}    version                            Current API version.
     * @apiSuccess {Bool}      status                             Response status.
     * @apiSuccess {String}    error                              Description error.
     *
     * @apiSuccess {String}    response.token                     Token.
     *
     * @apiSuccessExample Success-Response:
     *     HTTP/1.1 200 OK
     *   {
     *      "error": "",
     *       "version": 1,
     *       "response": {
     *          "token": "eb3d0b776b33638a5a34b0ed63b882b5"
     *       },
     *       "status": true
     *   }
     *
     * @apiErrorExample Error-Response:
     *
     *   {
     *      "error": "The password field is blank."
     *   }
     *
     */

    public function login()
    {
        if (!Module::isEnabled('apimodule')) {
            ApimoduleAuth::fail('module_disabled', 'The module is switched off.');
        }
        $passwd = Tools::getValue('password');
        $email = Tools::getValue('email');
        $passwd = is_string($passwd) ? trim($passwd) : '';
        $email = is_string($email) ? trim($email) : '';
        $bad = 'Invalid email or password';

        if ($email === '') {
            ApimoduleAuth::fail('bad_request', 'Email is empty.');
        } elseif (!Validate::isEmail($email)) {
            ApimoduleAuth::fail('bad_request', 'Invalid email address.');
        }
        if ($passwd === '') {
            ApimoduleAuth::fail('bad_request', 'The password field is blank.');
        }
        if (Tools::strlen($passwd) > 255) { // DoS bound; bcrypt reads 72 bytes, legacy md5 shops take more
            ApimoduleAuth::fail('bad_request', 'Invalid password.');
        }

        $scopes = ApimoduleAuth::startLoginAttempt($email); // counts this attempt; 5 per account / 20 per IP per 15 minutes

        $employee = new Employee();
        $loaded = $employee->getByEmail($email, $passwd);
        if ($loaded && !$employee->active) {
            $loaded = false;
        }
        if ($loaded && empty($employee->getAssociatedShops()) && !$employee->isSuperAdmin()) {
            $loaded = false; // manages no shop (any more)
        }
        if (!$loaded) {
            ApimoduleAuth::fail('invalid_credentials', $bad);
        }
        ApimoduleAuth::loginSucceeded($scopes);
        $token = ApimoduleAuth::issueToken($employee);

        header('Content-Type: application/json');
        die(json_encode(array(
            'status' => true,
            'version' => $this->API_VERSION,
            'response' => array('token' => $token, 'expires_in' => ApimoduleAuth::ttlSeconds())
        )));
    }
}
