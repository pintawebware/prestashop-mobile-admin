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
 * @author PrestaShop SA <contact@prestashop.com>
 * @copyright  2007-2016 PrestaShop SA
 * @license    http://opensource.org/licenses/afl-3.0.php  Academic Free License (AFL 3.0)
 *  International Registered Trademark & Property of PrestaShop SA
 */

/**
 * @since 1.5.0
 */
require_once _PS_MODULE_DIR_ . 'apimodule/classes/ApimoduleAuth.php';

class ApimoduleClientsModuleFrontController extends ModuleFrontController
{
    public $ssl = true;
    public $display_column_left = false;
    public $header = false;
    public $errors = [];
    public $API_VERSION = 2.0;
    public $return = [];
    private $employee;

    /**
     * @see FrontController::initContent()
     */
    public function initContent()
    {
        $this->return['status'] = false;

        $action = Tools::getValue('action');
        if (is_string($action) && $action !== '' && $this->authorize($action)) {
            switch ($action) {
                case 'list':
                    $this->getClientsList();
                    break;
                case 'info':
                    $this->getClientsInfo();
                    break;
                case 'orders':
                    $this->getClientsOrders();
                    break;
            }
        }
        if (empty($this->return['status']) && empty($this->return['error'])) {
            ApimoduleAuth::fail('unknown_action', 'No action');
        }
        header('Content-Type: application/json');
        die(json_encode($this->return));
    }

    /** Scalar request value as a positive int (arrays / junk -> 0). */
    private function intParam($name)
    {
        $v = Tools::getValue($name);
        return (is_string($v) || is_int($v)) && ctype_digit(trim((string)$v)) ? (int)trim((string)$v) : 0;
    }

    /** Scalar request value as a trimmed string (arrays -> ''). */
    private function strParam($name)
    {
        $v = Tools::getValue($name);
        return is_string($v) ? trim($v) : '';
    }

    /** Customer exists and belongs to one of the employee's shops. */
    private function customerAllowed($id)
    {
        $shop = Db::getInstance()->getValue('SELECT `id_shop` FROM `' . _DB_PREFIX_ . 'customer` WHERE `id_customer` = ' . (int)$id);
        return $shop !== false && in_array((int)$shop, ApimoduleAuth::shopIds($this->employee), true);
    }

    /** Token + back-office right of the employee's profile for the action (view / add / edit); ends the request on refusal. */
    private function authorize($action)
    {
        $rights = array();
        $this->employee = ApimoduleAuth::guard('AdminCustomers', isset($rights[$action]) ? $rights[$action] : 'view');
        return true;
    }


    /**
     * @api {get} index.php?action=list&fc=module&module=apimodule&controller=clients  getClients
     * @apiName GetClients
     * @apiGroup Clients
     *
     * @apiParam {Token} token your unique token.
     * @apiParam {Number} page number of the page.
     * @apiParam {Number} limit limit of the orders for the page.
     * @apiParam {String} fio full name of the client.
     * @apiParam {String} sort param for sorting clients(sum/quantity/date_add).
     *
     * @apiSuccess {Array[]}   response                           Array with content response.
     * @apiSuccess {Number}    version                            Current API version.
     * @apiSuccess {Bool}      status                             Response status.
     * @apiSuccess {String} response.client_id                    ID of the client.
     * @apiSuccess {String} response.fio                          Client's FIO.
     * @apiSuccess {Number} response.total                        Total sum of client's orders.
     * @apiSuccess {String} response.currency_code                Default currency of the shop.
     * @apiSuccess {String} response.quantity                     Total quantity of client's orders.
     *
     * @apiSuccessExample Success-Response:
     * HTTP/1.1 200 OK {
     *   "status": true,
     *   "response": {
     *       "clients": [
     *           {
     *               "client_id": "9",
     *               "fio": "тестовый  заказ",
     *               "total": "351.89",
     *               "quantity": "2",
     *               "currency_code": "UAH"
     *           },
     *           {
     *               "client_id": "8",
     *               "fio": "тестовый  заказ",
     *               "total": "36.60",
     *               "quantity": "1",
     *               "currency_code": "UAH"
     *           }
     *       ]
     *   },
     *   "version": 1
     * }
     * @apiErrorExample Error-Response:
     * {
     *      "Error" : "Not one client found",
     *      "version": 1.0,
     *      "Status" : false
     * }
     *
     *
     */
    public function getClientsList()
    {
        $page = $this->intParam('page');
        $limit = $this->intParam('limit');
        $fio = $this->strParam('fio');
        $sort = $this->strParam('sort');

        if ($page > 0 && $limit > 0) {
            $page = ($page - 1) * $limit;
        } else {
            $page = 0;
            $limit = 20;
        }
        if (empty($sort)) {
            $sort = 'date_add';
        }
        if (empty($fio)) {
            $fio = '';
        }
        if ($sort == 'total') {
            $sort = 'total_paid';
        }
        if (!in_array($sort, array('date_add', 'total_paid', 'sum', 'quantity'), true)) {
            $sort = 'date_add';
        }
        $this->return['status'] = false;
        $clients = $this->getClients(array('page' => $page, 'limit' => $limit, 'sort' => $sort, 'fio' => $fio));
        $response = [];
        $clients_to_response = [];
        if (count($clients) > 0) {
            $data = [];
            foreach ($clients as $client) {
                $data['client_id'] = $client['id_customer'];
                $data['fio'] = $client['firstname'] . ' ' . $client['lastname'];
                $data['total'] = number_format($client['sum'], 2, '.', '');
                $data['quantity'] = $client['quantity'];
                $data['currency_code'] = Context::getContext()->currency->iso_code;
                $clients_to_response[] = $data;
            }
            $response['clients'] = $clients_to_response;

            $this->return['status'] = true;
            $this->return['response'] = $response;
        } else {
            $this->return['status'] = true;
            $this->return['response']['clients'] = [];
        }
        $this->return['version'] = $this->API_VERSION;
        header('Content-Type: application/json');
        die(json_encode($this->return));
    }

    /**
     * @api {get} index.php?action=info&fc=module&module=apimodule&controller=clients getClientInfo
     * @apiName getClientInfo
     * @apiGroup Clients
     *
     * @apiParam {Token}  token                                   Your unique token.
     * @apiParam {Number} client_id                               Unique client ID.
     *
     * @apiSuccess {Array[]}  response                            Array with content response.
     * @apiSuccess {Number}   version                             Current API version.
     * @apiSuccess {Bool}     status                              Response status.
     *
     * @apiSuccess {String}  response.client_id                    ID of the client.
     * @apiSuccess {String}  response.fio                          Client's FIO.
     * @apiSuccess {String}  response.total                        Total sum of client's orders.
     * @apiSuccess {String}  response.quantity                     Total quantity of client's orders.
     * @apiSuccess {String}  response.email                        Client's email.
     * @apiSuccess {String}  response.telephone                    Client's telephone.
     * @apiSuccess {String}  response.currency_code                Default currency of the shop.
     * @apiSuccess {Integer} response.cancelled                    Total quantity of cancelled orders.
     * @apiSuccess {Integer} response.completed                    Total quantity of completed orders.
     *
     * @apiSuccessExample Success-Response:
     * HTTP/1.1 200 OK {
     *   "status": true,
     *   "response": {
     *       "client_id": "2",
     *       "fio": "Test Tests",
     *       "email": "y.haidai@pinta.com.ua",
     *       "telephone": [],
     *       "total": "32.39",
     *       "quantity": "1",
     *       "completed": 0,
     *       "cancelled": 0,
     *       "currency_code": "UAH"
     *   },
     *   "version": 1
     * }
     * @apiErrorExample Error-Response:
     * {
     *      "Error" : "Not one client found",
     *      "version": 1.0,
     *      "Status" : false
     * }
     *
     *
     */
    public function getClientsInfo()
    {

        $id = $this->intParam('client_id');
        $this->return['status'] = false;
        if ($id > 0) {
            if (!$this->customerAllowed($id)) {
                ApimoduleAuth::notFound('Can not found client with id = ' . $id);
            }
            $client = $this->getClientInfo($id);
            if ($client) {
                $data = [];
                $data['client_id'] = $client['id_customer'];
                $data['fio'] = $client['firstname'] . ' ' . $client['lastname'];
                $data['email'] = $client['email'];

                $data['telephone'] = $this->getPhones($id);

                $data['total'] = number_format($client['sum'], 2, '.', '');
                $data['quantity'] = $client['quantity'];

                $data['completed'] = $client['completed'];
                $data['cancelled'] = $client['cancelled'];
                $data['currency_code'] = Context::getContext()->currency->iso_code;
                $this->return['status'] = true;
                $this->return['response'] = $data;
            } else {
                $this->return['error'] = 'Can not found client with id = ' . $id;
            }
        } else {
            $this->return['error'] = 'You have not specified ID';
        }
        $this->return['version'] = $this->API_VERSION;
        header('Content-Type: application/json');
        die(json_encode($this->return));
    }

    private function getPhones($id)
    {
        $id_lang = $this->context->language->id;
        $customer = new Customer((int)$id);
        $array = $customer->getAddresses($id_lang);
        $phones = [];
        //var_dump($array);
        foreach ($array as $item) {
            if (!in_array($item['phone'], $phones)) {
                $trim = trim($item['phone']);
                if (!empty($trim)) {
                    $phones[] = str_replace(' ', '-', $trim);
                    // $phones = str_replace(' ','-',$trim);
                }
            }
        }
        return $phones;
    }

    /**
     * @api {get} index.php?action=orders&fc=module&module=apimodule&controller=clients  getClientOrders
     * @apiName getClientOrders
     * @apiGroup Clients
     *
     * @apiParam {Token} token                                    Your unique token.
     * @apiParam {Number} client_id                               Unique client ID.
     * @apiParam {String} sort                                    Param for sorting
     *                                                            orders(total/date_add/completed/cancelled).
     *
     * @apiSuccess {Array[]} response                             Array with content response.
     * @apiSuccess {Number}  version                              Current API version.
     * @apiSuccess {Bool}    status                               Response status.
     *
     * @apiSuccess {Array[]} response.orders                      Array of sales orders.
     * @apiSuccess {String}  response.orders.order_id             ID of the order.
     * @apiSuccess {String}  response.orders.order_number         Number of the order.
     * @apiSuccess {String}  response.orders.status               Status of the order.
     * @apiSuccess {String}  response.orders.currency_code        Default currency of the shop.
     * @apiSuccess {String}  response.orders.total                Total sum of the order.
     * @apiSuccess {String}  response.orders.date_add             Date added of the order.
     *
     * @apiSuccess {Array[]} response.statuses                    Array of statuses orders.
     * @apiSuccess {Array[]} response.statuses.id_order_state     ID of the status.
     * @apiSuccess {Array[]} response.statuses.id_lang            Status language id.
     * @apiSuccess {Array[]} response.statuses.name               Status name.
     *
     * @apiSuccessExample Success-Response:
     * HTTP/1.1 200 OK {
     * "status": true,
     * "response": {
     * "orders": [
     * {
     * "order_id": "6",
     * "order_number": "6",
     * "total": "32.39",
     * "date_add": "2018-01-04 09:22:22",
     * "currency_code": "UAH",
     * "status": "5"
     * }
     * ],
     * "statuses": [
     * {
     * "id_order_state": "1",
     * "id_lang": "1",
     * "name": "Ожидается оплата чеком"
     * },
     * {
     * "id_order_state": "2",
     * "id_lang": "1",
     * "name": "Платеж принят"
     * },
     * {
     * "id_order_state": "3",
     * "id_lang": "1",
     * "name": "В обработке"
     * }
     * ]
     * },
     * "version": 1
     * }
     * @apiErrorExample Error-Response:
     * {
     *      "Error" : "You have not specified ID",
     *      "version": 1.0,
     *      "Status" : false
     * }
     *
     *
     */

    public function getClientsOrders()
    {
        $id = $this->intParam('client_id');
        $sort = $this->strParam('sort');
        $this->return['status'] = false;
        $to_response = [];
        $response = [];
        $data = [];
        if ($id > 0) {
            if (!$this->customerAllowed($id)) {
                ApimoduleAuth::notFound('Can not found client with id = ' . $id);
            }
            if ($sort) {
                switch ($sort) {
                    case 'date_add':
                        $sort = 'date_add';
                        break;
                    case 'total':
                        $sort = 'total_paid';
                        break;
                    case 'completed':
                        $sort = 'completed';
                        break;
                    case 'cancelled':
                        $sort = 'cancelled';
                        break;
                    default:
                        $sort = 'date_add';
                }
            } else {
                $sort = 'date_add';
            }

            $orders = $this->getClientOrders($id, $sort);

            if ($orders) {
                foreach ($orders as $order) {
                    $data['order_id'] = $order['id_order'];
                    $data['order_number'] = $order['id_order'];
                    $data['total'] = number_format($order['total_paid'], 2, '.', '');
                    $data['date_add'] = $order['date_add'];
                    $data['currency_code'] = Context::getContext()->currency->iso_code;

                    if (!empty($order['name'])) {
                        $data['status'] = $order['name'];
                    } elseif (!empty($order['current_state'])) {
                        $data['status'] = $order['current_state'];
                    } else {
                        $data['status'] = '';
                    }
                    if (!empty($data['status'])) {
                        foreach ($this->orderStatusList() as $item) {
                            if ($item['id_order_state'] == $data['status']) {
                                $data['status'] = $item['name'];
                                break;
                            }
                        }
                    }
                    $to_response[] = $data;
                }
                $response['orders'] = $to_response;
                $response['statuses'] = $this->orderStatusList();

                $this->return['status'] = true;
                $this->return['response'] = $response;
            } else {
                $this->return['status'] = true;
                $this->return['response'] = ['orders' => []];
            }
        } else {
            $this->return['error'] = 'You have not specified ID';
        }

        $this->return['version'] = $this->API_VERSION;
        header('Content-Type: application/json');
        die(json_encode($this->return));
    }

    public function getClients($data = array())
    {
        $sql = "SELECT  SUM(o.total_paid) sum, COUNT(o.id_order) quantity, c.firstname, c.lastname, 
                        c.date_add, c.id_customer 
				FROM " . _DB_PREFIX_ . "orders AS o 
				LEFT JOIN " . _DB_PREFIX_ . "customer AS c ON c.id_customer = o.id_customer 
				WHERE c.id_customer != 0 " . ApimoduleAuth::shopSql($this->employee, 'o') . ApimoduleAuth::shopSql($this->employee, 'c');

        if (!empty($data['fio'])) {
            $params = [];
            foreach (explode(' ', (string)$data['fio']) as $value) {
                if ($value !== '') {
                    $params[] = pSQL($value, true);
                }
            }

            if ($params) {
                $sql .= " AND ( c.firstname LIKE '%" . $params[0] . "%' OR c.lastname LIKE '%" . $params[0] . "%' ";

                foreach ($params as $param) {
                    if ($param != $params[0]) {
                        $sql .= " OR c.firstname LIKE '%" . $params[0] . "%' OR  c.lastname LIKE '%" . $param . "%' ";
                    };
                }
                $sql .= " ) ";
            }
        }
        $sql .= " group by c.id_customer";

        if (!empty($data['sort']) && in_array($data['sort'], array('date_add', 'total_paid', 'sum', 'quantity'), true)) {
            $sql .= " ORDER BY " . $data['sort'] . " DESC";
        }

        $sql .= " LIMIT " . (int)$data['limit'] . " OFFSET " . (int)$data['page'];

        $results = Db::getInstance()->ExecuteS($sql);
        return $results;
    }

    public function getClientInfo($id)
    {
        $id = (int)$id;
        $shops = ApimoduleAuth::shopSql($this->employee, 'o');

        $sql = "SELECT  SUM(o.total_paid) sum, 
				COUNT(o.id_order) quantity, c.firstname, c.lastname, c.date_add, c.id_customer, c.email 
				FROM " . _DB_PREFIX_ . "orders AS o 
				LEFT JOIN " . _DB_PREFIX_ . "customer AS c ON c.id_customer = o.id_customer ";

        $sql .= "  WHERE c.id_customer = " . $id . $shops;
        $sql .= " group by c.id_customer";
        $results = Db::getInstance()->getRow($sql);

        $completed = "SELECT  COUNT(o.id_order) completed
					FROM " . _DB_PREFIX_ . "orders AS o 
					LEFT JOIN " . _DB_PREFIX_ . "customer AS c ON c.id_customer = o.id_customer 
					INNER JOIN " . _DB_PREFIX_ . "order_history as oh ON o.id_order=oh.id_order 
					WHERE c.id_customer = " . $id . $shops . " AND oh.id_order_state = 5 group by c.id_customer";

        $cancelled = "SELECT  COUNT(o.id_order) cancelled FROM " . _DB_PREFIX_ . "orders AS o 
					LEFT JOIN " . _DB_PREFIX_ . "customer AS c ON c.id_customer = o.id_customer 
					INNER JOIN " . _DB_PREFIX_ . "order_history as oh ON o.id_order=oh.id_order 
					WHERE c.id_customer = " . $id . $shops . " AND oh.id_order_state = 6 group by c.id_customer";

        if (Db::getInstance()->getRow($completed)) {
            $c = Db::getInstance()->getRow($completed);
            $results['completed'] = $c['completed'];
        } else {
            $results['completed'] = 0;
        }
        if (Db::getInstance()->getRow($completed)) {
            $c = Db::getInstance()->getRow($cancelled);
            $results['cancelled'] = $c['cancelled'];
        } else {
            $results['cancelled'] = 0;
        }

        return $results;
    }

    public function getClientOrders($id, $sort)
    {
        $id = (int)$id;
        $shops = ApimoduleAuth::shopSql($this->employee, 'o');
        if (!in_array($sort, array('date_add', 'total_paid', 'completed', 'cancelled'), true)) {
            $sort = 'date_add';
        }

        if ($sort != 'cancelled' && $sort != 'completed') {
            $sql = "SELECT o.id_order, o.total_paid, o.date_add, 
 						(SELECT id_order_state FROM " . _DB_PREFIX_ . "order_history as oh 
 						 WHERE o.id_order=oh.id_order ORDER BY id_order DESC LIMIT 0,1) as name
 						FROM " . _DB_PREFIX_ . "orders AS o 
						
						WHERE o.id_customer = " . $id . $shops;
//			INNER JOIN " . _DB_PREFIX_ . "order_history AS oh ON o.id_order=oh.id_order
            $sql .= "  ORDER BY " . $sort . " DESC";
            $results = Db::getInstance()->ExecuteS($sql);
        } elseif ($sort == 'cancelled') {
            $sql = "SELECT o.id_order, o.total_paid, o.date_add, 
					(SELECT id_order_state FROM " . _DB_PREFIX_ . "order_history as oh 
 						 WHERE o.id_order=oh.id_order ORDER BY id_order DESC LIMIT 0,1) as name
 						  FROM " . _DB_PREFIX_ . "orders AS o 
					
					WHERE o.id_customer = " . $id . $shops . " AND  oh.id_order_state != 6
					GROUP BY o.id_order ORDER BY o.date_add DESC";
            $sql2 = "SELECT o.id_order, o.total_paid, o.date_add, oh.id_order_state,o.current_state
 						 FROM " . _DB_PREFIX_ . "orders AS o 
                         INNER JOIN " . _DB_PREFIX_ . "order_history AS oh ON oh.id_order = o.id_order 
								 WHERE o.id_customer = " . $id . $shops . " AND   oh.id_order_state = 6 
								 GROUP BY o.id_order ORDER BY o.date_add DESC";

            $results = Db::getInstance()->ExecuteS($sql2);
        } elseif ($sort == 'completed') {
            $sql = "SELECT o.id_order, o.total_paid, o.date_add, 
 (SELECT id_order_state FROM " . _DB_PREFIX_ . "order_history as oh 
 						 WHERE o.id_order=oh.id_order ORDER BY id_order DESC LIMIT 0,1) as name
 						 FROM " . _DB_PREFIX_ . "orders AS o 
					
					WHERE o.id_customer = " . $id . $shops . " AND   oh.id_order_state != 5
					GROUP BY o.id_order ORDER BY o.date_add DESC";

            $sql2 = "SELECT o.id_order, o.total_paid, o.date_add, oh.id_order_state,o.current_state
 						 FROM " . _DB_PREFIX_ . "orders AS o 
					     INNER JOIN " . _DB_PREFIX_ . "order_history AS oh ON oh.id_order = o.id_order 
					WHERE o.id_customer = " . $id . $shops . " AND  oh.id_order_state = 5 
					GROUP BY o.id_order ORDER BY o.date_add DESC";
            $results = Db::getInstance()->ExecuteS($sql2);
        }
        return $results;
    }

    public function orderStatusList()
    {
        $sql = "SELECT id_order_state,id_lang, name FROM " . _DB_PREFIX_ . "order_state_lang WHERE id_lang = 1 ";
        $results = Db::getInstance()->ExecuteS($sql);
        return $results;
    }

    public function getMaxOrderPrice()
    {
        $sql = "SELECT MAX(total_paid) AS total FROM `" . _DB_PREFIX_ . "orders` as o
		            INNER JOIN " . _DB_PREFIX_ . "order_history as oh ON o.id_order=oh.id_order 
		            WHERE oh.id_order_state != '0'";
        $total = 0;
        if ($row = Db::getInstance()->getRow($sql)) {
            $total = number_format($row['total'], 2, '.', '');
        }
        return $total;
    }

    public function getOrders($data = array())
    {

        $sql = "SELECT o.id_order,o.date_add,o.total_paid, oh.id_order_state, c.firstname, c.lastname 
FROM " . _DB_PREFIX_ . "orders AS o 
					INNER JOIN " . _DB_PREFIX_ . "order_history as oh ON o.id_order=oh.id_order 
					INNER JOIN " . _DB_PREFIX_ . "customer as c ON c.id_customer=o.id_customer  ";
        if (!empty($data['filter'])) {
            if (!empty($data['filter']['order_status_id']) &&
                (int)($data['filter']['order_status_id']) != 0 &&
                $data['filter']['order_status_id'] != '') {
                $sql .= " WHERE oh.id_order_state = " . (int)$data['filter']['order_status_id'];
            } else {
                $sql .= " WHERE oh.id_order_state != 0 ";
            }
            if (!empty($data['filter']['fio']) && $data['filter']['fio'] != '') {
                $params = [];
                $newparam = explode(' ', pSQL((string)$data['filter']['fio'], true));

                foreach ($newparam as $key => $value) {
                    if ($value == '') {
                        unset($newparam[$key]);
                    } else {
                        $params[] = $value;
                    }
                }

                $sql .= " AND ( c.firstname LIKE '%" . $params[0] . "%' OR o.lastname LIKE '%" . $params[0] . "%'";

                foreach ($params as $param) {
                    if ($param != $params[0]) {
                        $sql .= " OR o.firstname LIKE '%" . $params[0] . "%' 
									OR o.lastname LIKE '%" . $param . "%'";
                    };
                }
                $sql .= " ) ";
            }
            if (!empty($data['filter']['min_price']) &&
                !empty($data['filter']['max_price']) &&
                $data['filter']['max_price'] != '' && $data['filter']['min_price'] != 0) {
                $sql .= " AND o.total > " . (float)$data['filter']['min_price'] .
                    " AND o.total <= " . (float)$data['filter']['max_price'];
            }
            if (!empty($data['filter']['date_min']) && $data['filter']['date_min'] != '') {
                $date_min = date('y-m-d', (int)strtotime((string)$data['filter']['date_min']));
                $sql .= " AND DATE_FORMAT(o.date_add,'%y-%m-%d') > '" . $date_min . "'";
            }
            if (!empty($data['filter']['date_max']) && $data['filter']['date_max'] != '') {
                $date_max = date('y-m-d', (int)strtotime((string)$data['filter']['date_max']));
                $sql .= " AND DATE_FORMAT(o.date_add,'%y-%m-%d') < '" . $date_max . "'";
            }
        } else {
            $sql .= " WHERE oh.id_order_state != 0 ";
        }
        $sql .= " GROUP BY o.id_order ORDER BY o.id_order DESC";

        $sql .= " LIMIT " . (int)$data['limit'] . " OFFSET " . (int)$data['page'];

        $results = Db::getInstance()->ExecuteS($sql);

        return $results;
    }
}
