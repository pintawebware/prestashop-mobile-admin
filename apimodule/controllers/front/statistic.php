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

class ApimoduleStatisticModuleFrontController extends ModuleFrontController
{
    public $ssl = true;
    public $display_column_left = false;
    public $header = false;
    public $errors = '';
    public $API_VERSION = 2.0;
        public $return = [];
    private $employee;


    /**
     * @see FrontController::initContent()
     */
    public function initContent()
    {
        $this->return['status'] = false;
                $this->employee = ApimoduleAuth::guard('AdminDashboard');
        $filter = Tools::getValue('filter');
        $filter = is_string($filter) ? trim($filter) : '';
        if (!empty($filter)) {
            $this->getStat($filter);
        }
        if (empty($this->errors)) {
            $this->errors = 'Filter empty!';
        }
        $this->return['error'] = $this->errors;
        header('Content-Type: application/json');
        die(json_encode($this->return));
    }


    /**
     * @api {get} /index.php?fc=module&module=apimodule&controller=statistic  getDashboardStatistic
     * @apiName getDashboardStatistic
     * @apiGroup Statistic
     *
     * @apiParam {String} filter Period for filter(day/week/month/year).
     * @apiParam {Token} token your unique token.
     *
     * @apiSuccess {Array[]}   response                           Array with content response.
     * @apiSuccess {Number}    version                            Current API version.
     * @apiSuccess {Bool}      status                             Response status.
     * @apiSuccess {Array[]}   response.xAxis               Period of the selected filter.
     * @apiSuccess {Array[]}   response.clients             Clients for the selected period.
     * @apiSuccess {Array[]}   response.orders              Orders for the selected period.
     * @apiSuccess {String}    response.currency_code       Default currency of the shop.
     * @apiSuccess {Number}    response.total_sales         Sum of sales of the shop.
     * @apiSuccess {String}    response.sale_year_total     Sum of sales of the current year.
     * @apiSuccess {String}    response.orders_total        Total orders of the shop.
     * @apiSuccess {String}    response.clients_total       Total clients of the shop.
     *
     * @apiSuccessExample Success-Response:
     * HTTP/1.1 200 OK {
     *           "response": {
     *               "xAxis": [
     *                  1,
     *                  2,
     *                  3,
     *                  4,
     *                  5,
     *                  6,
     *                  7
     *              ],
     *              "clients": [
     *                  0,
     *                  0,
     *                  0,
     *                  0,
     *                  0,
     *                  0,
     *                  0
     *              ],
     *              "orders": [
     *                  1,
     *                  0,
     *                  0,
     *                  0,
     *                  0,
     *                  0,
     *                  0
     *              ],
     *              "total_sales": "1920.00",
     *              "sale_year_total": "305.00",
     *              "currency_code": "UAH",
     *              "orders_total": "4",
     *              "clients_total": "3"
     *           },
     *           "status": true,
     *           "version": 1.0
     *  }
     *
     * @apiErrorExample Error-Response:
     *
     *     {
     *       "error": "Unknown filter set",
     *       "version": 1.0,
     *       "Status" : false
     *     }
     *
     */
    public function getStat($filter)
    {

                if (!in_array($filter, array('day', 'week', 'month', 'year'), true)) {
            $this->return['error'] = 'Unknown filter set';
            $this->return['status'] = false;
            header('Content-Type: application/json');
            die(json_encode($this->return));
        }
        $clients = $this->getTotalCustomers(array('filter' => $filter));
        $orders = $this->getTotalOrders(array('filter' => $filter));
        $data = [];
        if ($clients === false && $orders === false) {
            $this->return['error'] = 'Unknown filter set';
            $this->return['status'] = false;
            header('Content-Type: application/json');
            die(json_encode($this->return));
        } else {
            $clients_for_time = [];
            $orders_for_time = [];
            if ($filter == 'month') {
                $days = (int)date('t'); // ext-calendar is not installed everywhere
                $hours = range(1, $days);
                for ($i = 1; $i <= $days; $i++) {
                    $b = 0;
                    $o = 0;
                    if (!empty($clients)) {
                        foreach ($clients as $value) {
                            $day = strtotime($value['date_add']);
                            $day = date("d", $day);

                            if ($day == $i) {
                                $b = $b + 1;
                            }
                        }
                    }
                    $clients_for_time[] = $b;

                    if (!empty($orders)) {
                        foreach ($orders as $value) {
                            $day = strtotime($value['date_add']);
                            $day = date("d", $day);

                            if ($day == $i) {
                                $o = $o + 1;
                            }
                        }
                    }
                    $orders_for_time[] = $o;
                }
            } elseif ($filter == 'day') {
                $hours = range(0, 23);

                for ($i = 0; $i <= 23; $i++) {
                    $b = 0;
                    $o = 0;
                    if (!empty($clients)) {
                        foreach ($clients as $value) {
                            $hour = strtotime($value['date_add']);
                            $hour = date("h", $hour);

                            if ($hour == $i) {
                                $b = $b + 1;
                            }
                        }
                    }
                    $clients_for_time[] = $b;
                    if (!empty($orders)) {
                        foreach ($orders as $value) {
                            $day = strtotime($value['date_add']);
                            $day = date("h", $day);

                            if ($day == $i) {
                                $o = $o + 1;
                            }
                        }
                    }
                    $orders_for_time[] = $o;
                }
            } elseif ($filter == 'week') {
                $hours = range(1, 7);

                for ($i = 1; $i <= 7; $i++) {
                    $b = 0;
                    $o = 0;
                    if (!empty($clients)) {
                        foreach ($clients as $value) {
                            $date = strtotime($value['date_add']);

                            $f = date("N", $date);

                            if ($f == $i) {
                                $b = $b + 1;
                            }
                        }
                    }
                    $clients_for_time[] = $b;
                    if (!empty($orders)) {
                        foreach ($orders as $val) {
                            $day = strtotime($val['date_add']);
                            $day = date("N", $day);

                            if ($day == $i) {
                                $o = $o + 1;
                            }
                        }
                    }
                    $orders_for_time[] = $o;
                }
            } elseif ($filter == 'year') {
                $hours = range(1, 12);

                for ($i = 1; $i <= 12; $i++) {
                    $b = 0;
                    $o = 0;
                    if (!empty($clients)) {
                        foreach ($clients as $value) {
                            $date = strtotime($value['date_add']);

                            $f = date("m", $date);

                            if ($f == $i) {
                                $b = $b + 1;
                            }
                        }
                    }
                    $clients_for_time[] = $b;
                    if (!empty($orders)) {
                        foreach ($orders as $val) {
                            $day = strtotime($val['date_add']);
                            $day = date("m", $day);

                            if ($day == $i) {
                                $o = $o + 1;
                            }
                        }
                    }
                    $orders_for_time[] = $o;
                }
            }

            $data['xAxis'] = $hours;
            $data['clients'] = $clients_for_time;
            $data['orders'] = $orders_for_time;
        }

        //$sale_total = $this->getTotalSales();

        //$data['total_sales'] = number_format( $sale_total, 2, '.', '' );
        //$sale_year_total     = $this->getTotalSales( array( 'this_year' => true ) );

        $total = $this->getOrders([
            'total' => true
        ]);
        $totalQty = 0;
        $totalSum = 0;
        foreach ($total as $order) {
            $totalQty++;
            $totalSum += $order['total_paid'];
        }
        $data['total_sales'] = '' . $totalSum;
        $sale_year_total = $totalSum;

        $data['sale_year_total'] = number_format($sale_year_total, 2, '.', '');
        $orders_total = $this->getTotalOrders();
        $data['orders_total'] = $orders_total['cnt'];
        $clients_total = $this->getTotalCustomers();
        $data['clients_total'] = $clients_total['cnt'];
        $data['currency_code'] = Context::getContext()->currency->iso_code;

        $this->return['error'] = $this->errors;
        $this->return['status'] = true;
        $this->return['version'] = $this->API_VERSION;
        $this->return['response'] = $data;
        header('Content-Type: application/json');
        die(json_encode($this->return));
    }

    public function getTotalOrders($data = array())
    {

        if (isset($data['filter'])) {
            $sql = "SELECT  o.date_add FROM `" . _DB_PREFIX_ . "orders` as o
		            INNER JOIN " . _DB_PREFIX_ . "order_history as oh ON o.id_order=oh.id_order 
		            WHERE oh.id_order_state > '0'";
            if ($data['filter'] == 'day') {
                $sql .= " AND DATE(o.date_add) = DATE(NOW())";
            } elseif ($data['filter'] == 'week') {
                $date_start = strtotime('-' . date('w') . ' days');
                $sql .= "AND DATE(o.date_add) >= DATE('" . date('Y-m-d', $date_start) . "') ";
            } elseif ($data['filter'] == 'month') {
                $sql .= "AND DATE(o.date_add) >= '" . date('Y') . '-' . date('m') . '-1' . "' ";
            } elseif ($data['filter'] == 'year') {
                $sql .= "AND YEAR(o.date_add) = YEAR(NOW())";
            }

                        $sql .= ApimoduleAuth::shopSql($this->employee, 'o');
            $sql .= " GROUP BY o.id_order ";
            $results = Db::getInstance()->ExecuteS($sql);

            if (!$results) {
                $results = [];
            }
            return $results;
        } else {
                        $sql = "SELECT COUNT(*) as cnt FROM `" . _DB_PREFIX_ . "orders` as o WHERE 1" . ApimoduleAuth::shopSql($this->employee, 'o');
        }

        $results = Db::getInstance()->getRow($sql);

        return $results;
    }

    public function getTotalCustomers($data = array())
    {

        if (isset($data['filter'])) {
                        $sql = "SELECT c.date_add FROM `" . _DB_PREFIX_ . "customer` AS c ";
            if ($data['filter'] == 'day') {
                $sql .= " WHERE DATE(c.date_add) = DATE(NOW())";
            } elseif ($data['filter'] == 'week') {
                $date_start = strtotime('-' . date('w') . ' days');
                $sql .= "WHERE DATE(c.date_add) >= DATE('" . date('Y-m-d', $date_start) . "') ";
            } elseif ($data['filter'] == 'month') {
                $sql .= "WHERE DATE(c.date_add) >= '" . date('Y') . '-' . date('m') . '-1' . "' ";
            } elseif ($data['filter'] == 'year') {
                $sql .= "WHERE YEAR(c.date_add) = YEAR(NOW()) ";
                        } else {
                return false;
            }
            $sql .= ApimoduleAuth::shopSql($this->employee, 'c');
            $results = Db::getInstance()->ExecuteS($sql);
            if (!$results) {
                $results = [];
            }
            return $results;
        } else {
                        $sql = "SELECT COUNT(*) as cnt FROM `" . _DB_PREFIX_ . "customer` AS c WHERE 1" . ApimoduleAuth::shopSql($this->employee, 'c');
        }

        $results = Db::getInstance()->getRow($sql);

        return $results;
    }

    public function getTotalSales($data = array())
    {

        $sql = "SELECT SUM(o.total_paid) AS total FROM `" . _DB_PREFIX_ . "orders` as o
		            INNER JOIN " . _DB_PREFIX_ . "order_history as oh ON o.id_order=oh.id_order 
		            WHERE oh.id_order_state > '0'";

        if (!empty($data['this_year'])) {
                        $sql .= " AND DATE_FORMAT(o.date_add,'%Y') = DATE_FORMAT(NOW(),'%Y')";
        }
        $sql .= ApimoduleAuth::shopSql($this->employee, 'o');

        $results = Db::getInstance()->getRow($sql);

        return $results['total'];
    }

    public function getOrders($data = array())
    {
        $sql = "SELECT o.id_order,o.date_add,o.total_paid, oh.id_order_state, c.firstname, c.lastname 
FROM " . _DB_PREFIX_ . "orders AS o 
					INNER JOIN " . _DB_PREFIX_ . "order_history as oh ON o.id_order=oh.id_order 
					INNER JOIN " . _DB_PREFIX_ . "customer as c ON c.id_customer=o.id_customer  ";
        if (isset($data['filter'])) {
            if (isset($data['filter']['order_status_id']) &&
                (int)($data['filter']['order_status_id']) != 0 &&
                $data['filter']['order_status_id'] != '') {
                $sql .= " WHERE oh.id_order_state = " . (int)$data['filter']['order_status_id'];
            } else {
                $sql .= " WHERE oh.id_order_state != 0 ";
            }
            if (isset($data['filter']['fio']) && $data['filter']['fio'] != '') {
                $params = [];
                $newparam = explode(' ', (string)$data['filter']['fio']);

                foreach ($newparam as $key => $value) {
                    if ($value == '') {
                        unset($newparam[$key]);
                                        } else {
                        $params[] = pSQL($value, true);
                    }
                }

                                if (!$params) {
                    $params[] = '';
                }
                $sql .= " AND ( c.firstname LIKE '%" . $params[0] . "%' OR c.lastname LIKE '%" . $params[0] . "%'";

                foreach ($params as $param) {
                    if ($param != $params[0]) {
                        $sql .= " OR c.firstname LIKE '%" . $params[0] . "%' 
									OR c.lastname LIKE '%" . $param . "%'";
                    };
                }
                $sql .= " ) ";
            }
            if (!empty($data['filter']['min_price']) && !empty($data['filter']['max_price'])
                && $data['filter']['max_price'] != 0 && $data['filter']['min_price'] != 0) {
                $sql .= " AND o.total_paid > " . (float)$data['filter']['min_price'] . " AND o.total_paid <= " .
                    (float)$data['filter']['max_price'];
            }
            if (!empty($data['filter']['date_min'])) {
                $date_min = date('y-m-d', (int)strtotime((string)$data['filter']['date_min']));
                $sql .= " AND DATE_FORMAT(o.date_add,'%y-%m-%d') > '" . $date_min . "'";
            }
            if (!empty($data['filter']['date_max'])) {
                $date_max = date('y-m-d', (int)strtotime((string)$data['filter']['date_max']));
                $sql .= " AND DATE_FORMAT(o.date_add,'%y-%m-%d') < '" . $date_max . "'";
            }
        } else {
            $sql .= " WHERE oh.id_order_state != 0 ";
        }
                $sql .= ApimoduleAuth::shopSql($this->employee, 'o');
        $sql .= " GROUP BY o.id_order ORDER BY o.id_order DESC";
        if (!isset($data['total'])) {
            $sql .= " LIMIT " . (int)$data['limit'] . " OFFSET " . (int)$data['page'];
        }

//echo $sql;
        $results = Db::getInstance()->ExecuteS($sql);

        return $results;
    }
}
