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

class ApimoduleOrdersModuleFrontController extends ModuleFrontController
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
        $action = Tools::getValue('action');
        if (is_string($action) && $action !== '' && $this->authorize($action)) {
            switch ($action) {
                case 'list':
                    $this->getOrdersList();
                    break;
                case 'products':
                    $this->getOrderProducts();
                    break;
                case 'history':
                    $this->getOrdersHistory();
                    break;
                case 'info':
                    $this->getOrdersInfo();
                    break;
                case 'pad':
                    $this->getPaymentAndDelivery();
                    break;
                case 'status_update':
                    $this->statusUpdate();
                    break;
                case 'delivery_update':
                    $this->changeOrderDelivery();
                    break;
                case 'shipping_methods':
                    $this->getOrdersShippingMethod();
                    break;
                case 'payment_methods':
                    $this->getOrdersPaymentMethod();
                    break;
                case 'add_order':
                    $this->addOrder();
                    break;
            }
        }
        if (empty($this->return['status']) && empty($this->return['error'])) {
            ApimoduleAuth::fail('unknown_action', 'No action');
        }
        header('Content-Type: application/json');
        die(json_encode($this->return));
    }

    /** Token + back-office right of the employee's profile for the action (view / add / edit); ends the request on refusal. */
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

    /** Order of one of the employee's shops, otherwise a not_found answer. */
    private function loadOrder($id)
    {
        $id = (int)$id;
        $order = new Order($id);
        if (!Validate::isLoadedObject($order) || !in_array((int)$order->id_shop, ApimoduleAuth::shopIds($this->employee), true)) {
            ApimoduleAuth::notFound('Can not found order with id = ' . $id);
        }
        return $order;
    }

    private function authorize($action)
    {
        $rights = array('status_update' => 'edit', 'delivery_update' => 'edit', 'add_order' => 'add');
        $this->employee = ApimoduleAuth::guard('AdminOrders', isset($rights[$action]) ? $rights[$action] : 'view');
        return true;
    }


    /**
     * @api {get} /index.php?action=list&fc=module&module=apimodule&controller=orders  getOrders
     * @apiName GetOrders
     * @apiGroup Orders
     *
     * @apiParam {Token}     token your unique token.
     * @apiParam {Number}    page number of the page.
     * @apiParam {Number}    limit limit of the orders for the page.
     * @apiParam {Array[]}   filter Array of the filters.
     * @apiParam {String}    filter.fio full name of the client.
     * @apiParam {Number}    filter.order_status_id unique id of the order.
     * @apiParam {Number}    filter.min_price min price of order.
     * @apiParam {Number}    filter.max_price max price of order.
     * @apiParam {Date}      filter.date_min min date adding of the order.
     * @apiParam {Date}      filter.date_max max date adding of the order.
     *
     * @apiSuccess {Number}  version                          Current API version.
     * @apiSuccess {Bool}    status                           Response status.
     * @apiSuccess {Array[]} response                         Array with content response.
     * @apiSuccess {String}  response.total_quantity          Total quantity of the orders.
     * @apiSuccess {String}  response.currency_code           Default currency of the shop.
     * @apiSuccess {Number}  response.total_sum               Total amount of orders.
     * @apiSuccess {String}  response.max_price               Maximum order amount.
     * @apiSuccess {Number}  response.api_version             Current API version.
     *
     * @apiSuccess {Array[]} response.orders                  Array of the orders.
     * @apiSuccess {Array[]} response.statuses                Array of the order statuses.
     * @apiSuccess {String} response.orders.order_id          ID of the order.
     * @apiSuccess {String} response.orders.order_number      Number of the order.
     * @apiSuccess {String} response.orders.fio               Client's FIO.
     * @apiSuccess {String} response.orders.status            Status of the order.
     * @apiSuccess {String} response.orders.total             Total sum of the order.
     * @apiSuccess {String} response.orders.date_added        Date added of the order.
     * @apiSuccess {String} response.orders.currency_code     Currency of the order.
     *
     * @apiSuccess {String} response.statuses.name            Status Name.
     * @apiSuccess {String} response.statuses.order_status_id Status id.
     * @apiSuccess {String} response.statuses.language_id     Language id.
     *
     *
     * @apiSuccessExample Success-Response:
     * HTTP/1.1 200 OK {
     *  "status": true,
     *   "response": {
     *       "total_quantity": 14,
     *       "currency_code": "UAH",
     *       "total_sum": "1257.76",
     *       "orders": [
     *           {
     *               "order_number": "14",
     *               "order_id": "14",
     *               "fio": "тестовый  заказ",
     *               "status": "Ожидается оплата чеком",
     *               "total": "61.19",
     *               "date_add": "2019-01-07 23:24:56",
     *               "currency_code": "UAH"
     *           },
     *           {
     *               "order_number": "4",
     *               "order_id": "4",
     *               "fio": "John DOE",
     *               "status": "Ожидается оплата чеком",
     *               "total": "89.89",
     *               "date_add": "2018-01-04 09:10:54",
     *               "currency_code": "UAH"
     *           }
     *       ],
     *       "max_price": "367.19",
     *       "statuses": [
     *           {
     *               "id_order_state": "1",
     *               "id_lang": "1",
     *               "name": "Ожидается оплата чеком"
     *           },
     *           {
     *               "id_order_state": "2",
     *               "id_lang": "1",
     *               "name": "Платеж принят"
     *           }
     *       ],
     *   },
     *   "version": 1,
     *  "error": ""
     * }
     * @apiErrorExample Error-Response:
     * {
     *      "version": 1.0,
     *      "Status" : false
     * }
     *
     */
    public function getOrdersList()
    {
        $page = $this->intParam('page');
        $limit = $this->intParam('limit');
        $order_status_id = $this->intParam('order_status_id');
        $fio = $this->strParam('fio');
        $min_price = (float)$this->strParam('min_price');
        $max_price = (float)$this->strParam('max_price');
        $date_min = $this->strParam('date_min');
        $date_max = $this->strParam('date_max');
        $data = [];

        if ($page > 0 && $limit > 0) {
            $page = ($page - 1) * $limit;
        } else {
            $page = 0;
            $limit = 9999;
        }

        if (!empty($order_status_id) || !empty($fio) ||
            !empty($min_price) || !empty($max_price) ||
            !empty($date_min) || !empty($date_max)) {
            $filter = [];
            $filter['order_status_id'] = !empty($order_status_id) ? $order_status_id : '';
            $filter['fio'] = !empty($fio) ? $fio : '';
            $filter['min_price'] = !empty($min_price) ? $min_price : 1;
            $filter['max_price'] = !empty($max_price) ? $max_price : $this->getMaxOrderPrice();
            $filter['date_min'] = !empty($date_min) ? $date_min : '';
            $filter['date_max'] = !empty($date_max) ? $date_max : '';

            $orders = $this->getOrders(array('filter' => $filter, 'page' => $page, 'limit' => $limit));
            $total = $this->getOrders([
                'filter' => $filter,
                'total' => true
            ]);
        } else {
            $orders = $this->getOrders(array('page' => $page, 'limit' => $limit));
            $total = $this->getOrders([
                'total' => true
            ]);
        }
        $orders_to_response = [];

        $sum = 0;
        $quantity = 0;
        $statuses = $this->orderStatusList();

        $statusArray = [];
        foreach ($statuses as $one) :
            $statusArray[$one['id_order_state']] = $one['name'];
        endforeach;
        foreach ($orders as $order) {
            $sum = $sum + $order['total_paid'];
            $quantity++;
            $data['order_number'] = $order['id_order'];
            $data['order_id'] = $order['id_order'];
            $data['fio'] = $order['firstname'] . ' ' . $order['lastname'];

            $data['status'] = isset($statusArray[$order['id_order_state']]) ? $statusArray[$order['id_order_state']] : '';

            $data['total'] = number_format($order['total_paid'], 2, '.', '');
            $data['date_add'] = $order['date_add'];
            $data['currency_code'] = $order['currency'];
            $orders_to_response[] = $data;
        }
        $totalQty = 0;
        $totalSum = 0;
        foreach ($total as $order) {
            $totalQty++;
            $totalSum += $order['total_paid'];
        }

        $this->return['response']['total_quantity'] = $totalQty;
        $this->return['response']['currency_code'] = Context::getContext()->currency->iso_code;
        $this->return['response']['total_sum'] = number_format($totalSum, 2, '.', '');
        $this->return['response']['orders'] = $orders_to_response;
        $this->return['response']['max_price'] = $this->getMaxOrderPrice();

        $this->return['response']['statuses'] = $statuses;
        $this->return['response']['api_version'] = $this->API_VERSION;

        $this->return['version'] = $this->API_VERSION;

        $this->return['status'] = true;

        $this->return['error'] = $this->errors;
        header('Content-Type: application/json');
        die(json_encode($this->return));
    }


    /**
     * @api {get} /index.php?action=products&fc=module&module=apimodule&controller=orders  getOrderProducts
     * @apiName getOrderProducts
     * @apiGroup Orders
     *
     * @apiParam {Token} token your unique token.
     * @apiParam {ID} order_id unique order id.
     *
     *
     * @apiSuccess {Array[]}   response                           Array with content response.
     * @apiSuccess {Number}    version                            Current API version.
     * @apiSuccess {Bool}      status                             Response status.
     *
     * @apiSuccess {Array[]}   response.products                  Array of products.
     * @apiSuccess {String}    response.products.name             Name of the product.
     * @apiSuccess {String}    response.products.image            Picture of the product.
     * @apiSuccess {String}    response.products.model            Model of the product.
     * @apiSuccess {String}    response.products.quantity         Quantity of the product.
     * @apiSuccess {String}    response.products.price            Price of the product.
     * @apiSuccess {String}    response.products.product_id       Unique product id.
     * @apiSuccess {String}    response.products.discount         Percentage discount.
     * @apiSuccess {String}    response.products.discount_price   Cost with discount.
     *
     * @apiSuccess {Array[]}   response.products.options                   Array of of the product options.
     * @apiSuccess {String}    response.products.options.option_id         Option id.
     * @apiSuccess {String}    response.products.options.option_name       Option name.
     * @apiSuccess {String}    response.products.options.option_value_id   Option value id.
     * @apiSuccess {String}    response.products.options.option_value_name Option value name.
     * @apiSuccess {String}    response.products.options.language_id       Language id of options and option values.
     *
     * @apiSuccess {Array[]} response.features  Array of the features of the product
     * @apiSuccess {String} response.features.feature_id    Feature id.
     * @apiSuccess {String} response.features.language_id   Language id of options and option values.
     * @apiSuccess {String} response.features.feature_name  Feature name.
     * @apiSuccess {String} response.features.feature_value_id  Feature value id.
     * @apiSuccess {String} response.features.feature_value_name    Feature value name
     *
     *
     * @apiSuccess {Array[]}   response.total_order_price                  The array with a list of prices.
     * @apiSuccess {Number}    response.total_order_price.total_discount     The amount of the discount for the order.
     * @apiSuccess {Number}    response.total_order_price.total_price        Sum of product's prices.
     * @apiSuccess {Number}    response.total_order_price.shipping_price     Cost of the shipping.
     * @apiSuccess {Number}    response.total_order_price.total              Total order sum.
     * @apiSuccess {String}    response.total_order_price.currency_code      Currency of the order.
     *
     * @apiSuccessExample Success-Response:
     * HTTP/1.1 200 OK  {
     *   "status": true,
     *   "response": {
     *       "products": [
     *           {
     *               "image": "http://prestashop1721.pixy.pro/1-home_default/.jpg",
     *               "name": "Faded Short Sleeve T-shirts - Color : Orange, Size : S",
     *               "model": "",
     *               "quantity": 1,
     *               "price": "16.51",
     *               "product_id": "1",
     *               "discount_price": "0.000000",
     *               "discount": "0"
     *           }
     *       ],
     *       "total_order_price": {
     *           "total_discount": 47.38,
     *           "total_price": "89.89",
     *           "shipping_price": 2,
     *           "total": "91.89",
     *           "currency_code": "UAH"
     *       }
     *   },
     *   "version": 1
     * }
     * @apiErrorExample Error-Response:
     *
     *     {
     *          "error": "Can not found any products in order with id = 10",
     *          "version": 1.0,
     *          "Status" : false
     *     }
     *
     */
    public function getOrderProducts()
    {
        $id = $this->intParam('order_id');
        $this->return['status'] = false;
        if ($id > 0) {
            $order = $this->loadOrder($id);
            $products = $order->getProducts();

            if (count($products) > 0) {
                $id_lang = $this->context->language->id;
                $data = array();
                $total_discount_sum = 0;
                $shipping_price = 0;
                $total_price = 0;
                if (method_exists("ImageType", "getFormattedName")) {
                    $image_type = ImageType::getFormattedName('home');
                } else {
                    $image_type = 'home_' . 'default';
                }
                foreach ($products as $product) :
                    $productId = $product['id_product'];
                    $productObj = new Product($productId, false, $id_lang);

                    $array = [];
                    if (!empty($product['image'])) {
                        $image = Image::getCover($product['product_id']);
                        $linkObj = new Link();
                        $imagePath = $linkObj->getImageLink(
                            $productObj->link_rewrite,
                            $image['id_image'],
                            $image_type
                        );
                        $protocol = Configuration::get('PS_SSL_ENABLED') ? 'https://' : 'http://';
                        $array['image'] = (strrpos($imagePath, 'http') === 0) ? $imagePath : $protocol . $imagePath;
                    } else {
                        $array['image'] = '';
                    }

                    if (!empty($product['product_name'])) {
                        $array['name'] = strip_tags(htmlspecialchars_decode($product['product_name']));
                    } else {
                        $array['name'] = '';
                    }
                    if (!empty($product['model'])) {
                        $array['model'] = $product['model'];
                    } else {
                        $array['model'] = '';
                    }
                    if (!empty($product['product_quantity']) && $product['product_quantity'] != 0) {
                        $array['quantity'] = (int)$product['product_quantity'];
                    } else {
                        $array['quantity'] = (int)$product['minimal_quantity'];
                    }
                    if (!empty($product['total_price_tax_incl'])) {
                        $array['price'] = number_format(
                            $product["unit_price_tax_incl"],
                            2,
                            '.',
                            ''
                        );
                    } else {
                        $array['price'] = 0;
                    }
                    $array['product_id'] = $product['product_id'];

                    $array['discount_price'] = $product['product_quantity_discount'];
                    $array['discount'] = $product['quantity_discount'];
                    $array['options'] = $this->getOptionsByProductAttributeId($product['product_attribute_id']);
                    $array['features'] = $this->getFeatureByProductAttributeId($product['product_id']);
                    $total_discount_sum += $product['product_quantity_discount'];

                    $shipping_price += $product['additional_shipping_cost'];

                    $data['products'][] = $array;
                endforeach;


                $total_price = $order->total_products_wt;
                $total = $order->total_paid;

                $data['total_order_price'] = array(
                    'total_discount' => $total_discount_sum,
                    'total_price' => number_format($total_price, 2, '.', ''),
                    'shipping_price' => +number_format(
                        $order->total_shipping,
                        2,
                        '.',
                        ''
                    ),
                    'total' => number_format($total, 2, '.', ''),
                    'currency_code' => Currency::getCurrencyInstance($order->id_currency)->iso_code
                );

                $this->return['response'] = $data;
                $this->return['status'] = true;
            } else {
                $this->return['error'] = 'Can not found any products in order with id = ' . $id;
            }
        } else {
            $this->return['error'] = 'You have not specified ID';
        }

        $this->return['version'] = $this->API_VERSION;
        header('Content-Type: application/json');
        die(json_encode($this->return));
    }


    private function getOptionsByProductAttributeId($id)
    {
        $id_product_attribute = (int)$id;
        $id_lang = $this->context->language->id;

        $id_attribute_query = "SELECT
                              a.id_attribute       option_value_id,
                              a.id_attribute_group option_id,
                              al.id_lang           language_id,
                              al.name              option_value_name,
                              agl.name             option_name
                             FROM       " . _DB_PREFIX_ . "product_attribute_combination pac
                             INNER JOIN " . _DB_PREFIX_ . "attribute                     a
                             INNER JOIN " . _DB_PREFIX_ . "attribute_group_lang          agl
                             INNER JOIN " . _DB_PREFIX_ . "attribute_lang                al
                             WHERE  pac.id_product_attribute = " . (int)$id_product_attribute . " 
                             AND    a.id_attribute = pac.id_attribute
                             AND    al.id_attribute = a.id_attribute
                             AND    al.id_lang = $id_lang 
                             AND    agl.id_attribute_group = a.id_attribute_group
                             AND    agl.id_lang = $id_lang";
        $id_attribute_result = Db::getInstance()->ExecuteS($id_attribute_query);

        return $id_attribute_result;
    }

    private function getFeatureByProductAttributeId($id)
    {
        $id_product = (int)$id;
        $id_lang = $this->context->language->id;

        $id_feature_query = "SELECT " . _DB_PREFIX_ . "feature.id_feature feature_id,
                                " . _DB_PREFIX_ . "feature_lang.id_lang language_id ,
                                " . _DB_PREFIX_ . "feature_lang.name feature_name,
                                " . _DB_PREFIX_ . "feature_value_lang.id_feature_value feature_value_id,
                                " . _DB_PREFIX_ . "feature_value_lang.value feature_value_name

                                FROM " . _DB_PREFIX_ . "feature, " . _DB_PREFIX_ . "feature_lang, " .
            _DB_PREFIX_ . "feature_product," . _DB_PREFIX_ . "feature_value, " .
            _DB_PREFIX_ . "feature_value_lang

                                WHERE 
                                " . _DB_PREFIX_ . "feature.id_feature = " . _DB_PREFIX_ . "feature_lang.id_feature
                                AND " . _DB_PREFIX_ . "feature.id_feature = " .
            _DB_PREFIX_ . "feature_product.id_feature
                                AND " . _DB_PREFIX_ . "feature.id_feature = " . _DB_PREFIX_ . "feature_value.id_feature
                                AND " . _DB_PREFIX_ . "feature_value.id_feature_value = " .
            _DB_PREFIX_ . "feature_value_lang.id_feature_value
                                AND " . _DB_PREFIX_ . "feature_product.id_feature_value = " .
            _DB_PREFIX_ . "feature_value.id_feature_value
                                AND " . _DB_PREFIX_ . "feature_lang.id_lang = " . $id_lang . "
                                AND " . _DB_PREFIX_ . "feature_value_lang.id_lang = " . $id_lang . "
                                AND " . _DB_PREFIX_ . "feature_product.id_product =" . (int)$id_product;
        $id_feature_result = Db::getInstance()->ExecuteS($id_feature_query);

        return $id_feature_result;
    }


    /**
     * @api {get} /index.php?action=history&fc=module&module=apimodule&controller=orders  getOrderHistory
     * @apiName getOrderHistory
     * @apiGroup Orders
     *
     * @apiParam {Number} order_id unique order ID.
     * @apiParam {Token} token your unique token.
     *
     * @apiSuccess {Number}    version                            Current API version.
     * @apiSuccess {Bool}      status                             Response status.
     *
     * @apiSuccess {Array[]}   response                           Array with content response.
     * @apiSuccess {Array[]}   response.orders                    An array with information about the order.
     * @apiSuccess {String}    response.orders.name               Status of the order.
     * @apiSuccess {String}    response.orders.order_status_id    ID of the status of the order.
     * @apiSuccess {String}    response.orders.date_add           Date of adding status of the order.
     * @apiSuccess {String}    response.orders.comment            Some comment added from manager.
     * @apiSuccess {Array[]}   response.statuses                  Statuses list for order.
     *
     * @apiSuccess {String}    response.statuses.name             Status name.
     * @apiSuccess {String}    response.statuses.id_lang          Language id.
     * @apiSuccess {String}    response.statuses.id_order_state  Status id.
     *
     * @apiSuccessExample Success-Response:
     * HTTP/1.1 200 OK {
     * "status": true,
     * "response": {
     * "orders": [
     * {
     * "name": "Ожидается оплата чеком",
     * "order_status_id": "1",
     * "date_add": "2018-01-04 09:10:55",
     * "comment": ""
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
     *          "error": "Can not found any statuses for order with id = 5",
     *          "version": 1.0,
     *          "Status" : false
     * }
     */

    public function getOrdersHistory()
    {
        $id = $this->intParam('order_id');
        if ($id > 0) {
            $order = $this->loadOrder($id);
            $id_lang = $this->context->language->id;
            $history = $order->getHistory($id_lang);
            $data = array();
            $response = [];
            $statuses = $this->orderStatusList();
            $statusArray = [];
            foreach ($statuses as $one) :
                $statusArray[$one['id_order_state']] = $one['name'];
            endforeach;

            if (!empty($history)) {
                foreach ($history as $item) :
                    $statusId = $item['id_order_state'];
                    $data['name'] = isset($statusArray[$statusId]) ? $statusArray[$statusId] : '';
                    $data['order_status_id'] = $statusId;
                    $data['date_add'] = $item['date_add'];
                    $data['comment'] = '';
                    $response['orders'][] = $data;
                endforeach;

                $response['statuses'] = $statuses;

                $this->return['status'] = true;
                $this->return['response'] = $response;
            } else {
                $this->return['status'] = false;
                $this->return['error'] = 'Can not found any statuses for order with id = ' . $id;
            }
        } else {
            $this->return['status'] = false;
            $this->return['error'] = 'You have not specified ID';
        }
        $this->return['version'] = $this->API_VERSION;
        header('Content-Type: application/json');
        die(json_encode($this->return));
    }

    /**
     * @api {get} /index.php?action=info&fc=module&module=apimodule&controller=orders  getOrderInfo
     * @apiName getOrderInfo
     * @apiGroup Orders
     *
     * @apiSuccess {Number}    version                            Current API version.
     * @apiSuccess {Bool}      status                             Response status.
     *
     * @apiSuccess {Number}    version                            Current API version.
     * @apiSuccess {Bool}      status                             Response status.
     * @apiSuccess {Array[]}   response                           Array with content response.
     *
     * @apiSuccess {String}    response.order_number              Number of the order.
     * @apiSuccess {String}    response.fio                       Client's FIO.
     * @apiSuccess {String}    response.status                    Status of the order.
     * @apiSuccess {String}    response.email                     Client's email.
     * @apiSuccess {String}    response.telephone                 Client's phone.
     * @apiSuccess {String}    response.total                     Total sum of the order.
     * @apiSuccess {String}    response.currency_code             Default currency of the shop.
     * @apiSuccess {String}    response.date_add                  Date added of the order.
     * @apiSuccess {Array[]}   response.statuses                  Statuses list for order.
     *
     * @apiSuccess {String}    response.statuses.id_lang          Language id
     * @apiSuccess {String}    response.statuses.name             Status name
     * @apiSuccess {String}    response.statuses.id_order_state   Status id
     *
     * @apiSuccessExample Success-Response:
     * HTTP/1.1 200 OK {
     *   "status": true,
     *   "response": {
     *       "order_number": 4,
     *       "fio": "John DOE",
     *       "email": "pub@prestashop.com",
     *       "telephone": "0102030405",
     *       "date_add": "2018-01-04 09:10:54",
     *       "total": "89.89",
     *       "status": "Ожидается оплата чеком",
     *       "statuses": [
     *           {
     *               "id_order_state": "1",
     *               "id_lang": "1",
     *               "name": "Ожидается оплата чеком"
     *           },
     *           {
     *               "id_order_state": "2",
     *               "id_lang": "1",
     *               "name": "Платеж принят"
     *           }
     *       ],
     *       "currency_code": "UAH"
     *   },
     *   "version": 1
     * }
     *
     * @apiErrorExample Error-Response:
     *
     *     {
     *       "error" : "Can not found order with id = 5",
     *       "version": 1.0,
     *       "Status" : false
     *     }
     */
    public function getOrdersInfo()
    {
        $id = $this->intParam('order_id');

        $this->return['status'] = false;
        if ($id > 0) {
            $order = $this->loadOrder($id);

            $data = array();
            $statuses = $this->orderStatusList();
            $statusArray = [];
            foreach ($statuses as $one) :
                $statusArray[$one['id_order_state']] = $one['name'];
            endforeach;

            $idc = $order->id_customer;
            $customer = new Customer($idc);
            $id_address = $order->id_address_delivery;
            $id_address_invoice = $order->id_address_invoice;
            $oad = new Address($id_address);

            if ($order) {
                $data['order_number'] = $order->id;

                $addressDeliveryVat = $customer->getSimpleAddress($id_address)['vat_number'] ?? '';
                $addressInvoiceVat = $customer->getSimpleAddress($id_address_invoice)['vat_number'] ?? '';

                $addressDeliveryDni = $customer->getSimpleAddress($id_address)['dni'] ?? '';
                $addressInvoiceDni = $customer->getSimpleAddress($id_address_invoice)['dni'] ?? '';

                $data['vat_number_delivery'] = $addressDeliveryVat;
                $data['vat_number_invoice'] = $addressInvoiceVat;

                $data['dni_number_delivery'] = $addressDeliveryDni;
                $data['dni_number_invoice'] = $addressInvoiceDni;

                if (!empty($customer->firstname) && !empty($customer->lastname)) {
                    $data['fio'] = $customer->firstname . ' ' . $customer->lastname;
                }
                if (!empty($customer->email)) {
                    $data['email'] = $customer->email;
                } else {
                    $data['email'] = '';
                }
                if (!empty($oad->phone)) {
                    $trim = trim($oad->phone);
                    $phone = str_replace(' ', '-', $trim);
                    $data['telephone'] = $phone;
                    /*$data['address1'] = trim($oad->address1);
                    $data['city'] = trim($oad->city);*/
                } else {
                    $data['telephone'] = '';
                }


                $data['date_add'] = $order->date_add;

                if (!empty($order->total_paid)) {
                    $data['total'] = number_format($order->total_paid, 2, '.', '');
                }
                if (!empty($order->current_state)) {
                    $data['status'] = isset($statusArray[$order->current_state]) ? $statusArray[$order->current_state] : '';
                } else {
                    $data['status'] = '';
                }

                $data['statuses'] = $statuses;
                $data['currency_code'] = Currency::getCurrency($order->id_currency)["iso_code"];

                $this->return['status'] = true;
                $this->return['response'] = $data;
            } else {
                $this->return['error'] = 'Can not found order with id = ' . $id;
            }
        } else {
            $this->return['error'] = 'You have not specified ID';
        }

        $this->return['version'] = $this->API_VERSION;
        header('Content-Type: application/json');
        die(json_encode($this->return));
    }


    /**
     * @api {get} /index.php?action=pad&fc=module&module=apimodule&controller=orders  getOrderPaymentAndDelivery
     * @apiName getOrderPaymentAndDelivery
     * @apiGroup Orders
     *
     * @apiParam {Number} order_id unique order ID.
     * @apiParam {Token} token your unique token.
     *
     * @apiSuccess {Number}    version                            Current API version.
     * @apiSuccess {Bool}      status                             Response status.
     * @apiSuccess {Array[]}   response                           Array with content response.
     * @apiSuccess {String}    response.payment_method            Payment method.
     * @apiSuccess {String}    response.shipping_method           Shipping method.
     * @apiSuccess {String}    response.shipping_address          Shipping address.
     * @apiSuccess {String}    response.shipping_phone            Shipping phone.
     * @apiSuccess {String}    response.payment_phone             Payment phone.
     * @apiSuccess {String}    response.payment_address           Payment address.
     *
     * @apiSuccessExample Success-Response:
     * HTTP/1.1 200 OK {
     *   "status": true,
     *   "response": {
     *       "shipping_address": "TEst address Dnepr ",
     *       "payment_method": "Payment by check",
     *       "shipping_method": "Доставка завтра!"
     *       "shipping_phone": "0102030405",
     *       "payment_phone": "0102030405",
     *       "payment_address": "TEst address Dnepr ",
     *   },
     *   "version": 1
     * }
     * @apiErrorExample Error-Response:
     *
     *    {
     *      "error": "Can not found order with id = 90",
     *      "version": 1.0,
     *      "Status" : false
     *   }
     *
     */
    public function getPaymentAndDelivery()
    {
        $id = $this->intParam('order_id');

        $this->return['status'] = false;
        if ($id > 0) {
            $order = $this->loadOrder($id);
            $address_delivery = new Address((int)$order->id_address_delivery);
            $address_payment = new Address((int)$order->id_address_invoice);
            $id_carrier = $order->id_carrier;
            $carriers = new Carrier($id_carrier);
            foreach ((array)$carriers->delay as $one) :
                $shipping_method = $one;
            endforeach;
            $data = array();
            $statuses = $this->orderStatusList();
            $statusArray = [];
            foreach ($statuses as $one) :
                $statusArray[$one['id_order_state']] = $one['name'];
            endforeach;


            if ($order) {
                $data['shipping_address'] = '';
                $data['payment_address'] = '';
                $data['shipping_phone'] = '';
                $data['payment_phone'] = '';
                $data['payment_method'] = '';
                $data['shipping_phone_mobile'] = '';

                if (!empty($order->payment)) {
                    $data['payment_method'] = $order->payment;
                }
                if (!empty($shipping_method)) {
                    $data['shipping_method'] = $shipping_method;
                }
                if (!empty($address_delivery->address1)) {
                    $data['shipping_address'] .= $address_delivery->address1 . " ";
                }
                if (!empty($address_delivery->city)) {
                    $data['shipping_address'] .= $address_delivery->city . " ";
                }
                if (!empty($address_delivery->phone)) {
                    $data['shipping_phone'] .= $address_delivery->phone;
                }
                if (!empty($address_delivery->phone_mobile)) {
                    $data['shipping_phone_mobile'] .= $address_delivery->phone_mobile;
                }

                if (!empty($address_payment->address1)) {
                    $data['payment_address'] .= $address_payment->address1 . " ";
                }
                if (!empty($address_payment->city)) {
                    $data['payment_address'] .= $address_payment->city . " ";
                }
                if (!empty($address_payment->phone)) {
                    $data['payment_phone'] .= $address_payment->phone;
                }
                if (!empty($address_payment->phone_mobile)) {
                    $data['payment_phone'] .= $address_payment->phone_mobile;
                }

                $this->return['status'] = true;
                $this->return['response'] = $data;
            } else {
                $this->return['error'] = 'Can not found order with id = ' . $id;
            }
        } else {
            $this->return['error'] = 'You have not specified ID';
        }

        $this->return['version'] = $this->API_VERSION;
        header('Content-Type: application/json');
        die(json_encode($this->return));
    }

    /**
     * @api {get} index.php?action=status_update&fc=module&module=apimodule&controller=orders  statusUpdate
     * @apiName update Order Status
     * @apiGroup Orders
     *
     * @apiParam {Number} order_id  unique order ID.
     * @apiParam {Number} status_id unique status ID.
     * @apiParam {Token} token your unique token.
     *
     * @apiSuccess {Number}    version                            Current API version.
     * @apiSuccess {Bool}      status                             Response status.
     * @apiSuccess {Array[]}   response                           Array with content response.
     * @apiSuccess {String}    response.name                      Status name.
     * @apiSuccess {String}    response.date_add                  Date of change.
     * @apiSuccessExample Success-Response:
     * HTTP/1.1 200 OK {
     *  "status": true,
     *   "response": {
     *       "name": "Платеж принят",
     *       "date_add": "2019-01-14 13:21:02"
     *   },
     *   "version": 1
     * }
     * @apiErrorExample Error-Response:
     *
     *    {
     *      "error": "Can not found order with id = 90",
     *      "version": 1.0,
     *      "Status" : false
     *   }
     *
     */
    public function statusUpdate()
    {
        $statusId = $this->intParam('status_id');
        $orderId = $this->intParam('order_id');
        $inform = $this->strParam('inform');
        $this->return['status'] = false;
        if ($statusId > 0 && $orderId > 0) {
            $this->loadOrder($orderId);
            if (!Db::getInstance()->getValue('SELECT `id_order_state` FROM `' . _DB_PREFIX_ . 'order_state` WHERE `id_order_state` = ' . $statusId)) {
                $this->return['error'] = 'Unknown status id = ' . $statusId;
                $this->return['version'] = $this->API_VERSION;
                header('Content-Type: application/json');
                die(json_encode($this->return));
            }
            $sql = "SELECT id_order_history FROM " . _DB_PREFIX_ . "order_history as oh WHERE oh.id_order = " . $orderId;


            if ($row = Db::getInstance()->getRow($sql)) {
                Db::getInstance()->insert('order_history', array(
                    'id_employee' => (int)$this->employee->id,
                    'id_order' => $orderId,
                    'id_order_state' => $statusId,
                    'date_add' => date('Y-m-d H:i:s')
                ));
                $insert_id = Db::getInstance()->Insert_ID();
                $sql = "UPDATE " . _DB_PREFIX_ . "orders SET current_state = " . $statusId . " WHERE id_order = " . $orderId;

                Db::getInstance()->query($sql);


                if (filter_var($inform, FILTER_VALIDATE_BOOLEAN)) {
                    $sql = "SELECT c.email, c.firstname  FROM " . _DB_PREFIX_ . "customer AS c
				        INNER JOIN " . _DB_PREFIX_ . "orders as o ON c.id_customer = o.id_customer                    
				        WHERE o.id_order = " . $orderId;
                    $d = Db::getInstance()->getRow($sql);

                    if ($d) {
                        $order = new Order($orderId);
                        $history = new OrderHistory($insert_id);
                        $templateVars = array();
                        $version = _PS_VERSION_;
                        $arr = explode('.', $version);
                        if (count($arr) > 1) {
                            $subversion = $arr[1];
                            if ($subversion < 6) {
                                $history->id_order = $orderId;
                                $history->addWithemail();
                            } else {
                                $history->sendEmail($order, $templateVars);
                            }
                        } else {
                            $history->sendEmail($order, $templateVars);
                        }
                    }
                }
                $sql = "SELECT os.name,oh.date_add FROM " . _DB_PREFIX_ . "order_history as oh
						INNER JOIN " . _DB_PREFIX_ . "order_state_lang as os ON oh.id_order_state = os.id_order_state 
				
				            WHERE os.id_lang = 1 and oh.id_order = " . $orderId . " ORDER BY oh.date_add DESC";
                $data = [];
                if ($row = Db::getInstance()->getRow($sql)) {
                    $data = [
                        'name' => $row['name'],
                        'date_add' => $row['date_add']
                    ];
                }
                $this->return['response'] = $data;
                $this->return['status'] = true;
            } else {
                $this->return['error'] = 'Can not found order with id = ' . $orderId;
            }
        } else {
            $this->return['error'] = "You have not specified order Id or status Id";
        }

        $this->return['version'] = $this->API_VERSION;
        header('Content-Type: application/json');
        die(json_encode($this->return));
    }

    /**
     * @api {get} index.php?action=delivery_update&fc=module&module=apimodule&controller=orders  changeOrderDelivery
     * @apiName update Order Delivery
     * @apiGroup Orders
     *
     * @apiParam {String} address New shipping address.
     * @apiParam {String} city New shipping city.
     * @apiParam {Number} order_id unique order ID.
     * @apiParam {Token} token your unique token.
     *
     * @apiSuccess {Number} version  Current API version.
     * @apiSuccess {Boolean} response Status of change address.
     *
     * @apiSuccessExample Success-Response:
     *     HTTP/1.1 200 OK
     *   {
     *         "status": true,
     *         "version": 1.0
     *    }
     * @apiErrorExample Error-Response:
     *
     *     {
     *       "error": "Can not change address",
     *       "version": 1.0,
     *       "Status" : false
     *     }
     *
     */
    public function changeOrderDelivery()
    {
        $order_id = $this->intParam('order_id');
        $address = $this->strParam('address');
        $city = $this->strParam('city');
        $order = $this->loadOrder($order_id);
        $sql = "UPDATE " . _DB_PREFIX_ . "address SET address1 = '" . pSQL($address) . "'";
        if (!empty($city)) {
            $sql .= " , city = '" . pSQL($city) . "'";
        }
        $sql .= " WHERE id_address = " . (int)$order->id_address_delivery;

        Db::getInstance()->query($sql);

        $this->return['status'] = true;
        $this->return['version'] = $this->API_VERSION;
        header('Content-Type: application/json');
        die(json_encode($this->return));
    }

    public function orderStatusList()
    {
        $id_lang = $this->context->language->id;
        $sql = "SELECT id_order_state,id_lang, name FROM " . _DB_PREFIX_ . "order_state_lang WHERE id_lang = " . $id_lang;
        $results = Db::getInstance()->ExecuteS($sql);
        return $results;
    }

    public function getMaxOrderPrice()
    {
        $sql = "SELECT MAX(total_paid) AS total FROM `" . _DB_PREFIX_ . "orders` as o
		            WHERE o.current_state != '0'" . ApimoduleAuth::shopSql($this->employee, 'o');
        $total = 0;
        if ($row = Db::getInstance()->getRow($sql)) {
            $total = number_format($row['total'], 2, '.', '');
        }
        return $total;
    }


    public function getOrders($data = array())
    {

        // $sql = "SELECT o.id_order,o.date_add,o.total_paid, oh.id_order_state, c.firstname, c.lastname
        // FROM " . _DB_PREFIX_ . "orders AS o
        // 			INNER JOIN " . _DB_PREFIX_ . "order_history as oh ON o.id_order=oh.id_order
        // 			INNER JOIN " . _DB_PREFIX_ . "customer as c ON c.id_customer=o.id_customer  ";
        $sql = "SELECT o.id_order,o.date_add,o.total_paid, o.id_currency, o.current_state AS id_order_state,
 cur.iso_code as currency, c.firstname, c.lastname FROM " . _DB_PREFIX_ . "orders AS o 
			INNER JOIN " . _DB_PREFIX_ . "customer as c ON c.id_customer=o.id_customer 
			INNER JOIN " . _DB_PREFIX_ . "currency as cur ON cur.id_currency=o.id_currency";

        if (!empty($data['filter'])) {
            if (!empty($data['filter']['order_status_id']) &&
                (int)($data['filter']['order_status_id']) != 0 &&
                $data['filter']['order_status_id'] != '') {
                $sql .= " WHERE o.current_state = " . (int)$data['filter']['order_status_id'];
            } else {
                $sql .= " WHERE o.current_state != 0 ";
            }
            if (!empty($data['filter']['fio']) && $data['filter']['fio'] != '') {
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
            $sql .= " WHERE o.current_state != 0 ";
        }
        $sql .= ApimoduleAuth::shopSql($this->employee, 'o');
        $sql .= " GROUP BY o.id_order ORDER BY o.id_order DESC";
        if (empty($data['total'])) {
            $sql .= " LIMIT " . (int)$data['limit'] . " OFFSET " . (int)$data['page'];
        }

        $results = Db::getInstance()->ExecuteS($sql);

        return $results;
    }
    /**
     * @api {get} index.php?action=add_order&fc=module&module=apimodule&controller=orders  addOrder
     * @apiName add Order
     * @apiGroup Orders
     *
     * @apiParam {Number} customer_id  unique customer ID.
     * @apiParam {Number} payment_module_id payment method ID.
     * @apiParam {Number} carrier_id shipping method ID.
     * @apiParam {Number} id_order_state order status ID.
     * @apiParam {Array[]}   products Array of the products.
     * @apiParam {Number}    products.id id product.
     * @apiParam {Number}    products.quantity quantity product.
     * @apiParam {Token} token your unique token.
     *
     * @apiSuccess {Number}    version                            Current API version.
     * @apiSuccess {Bool}      status                             Response status.
     * @apiSuccess {Array[]}   response                           Array with content response.
     * @apiSuccess {String}    response.order_id                  Order Id.
     * @apiSuccess {String}    response.date_add                  Date of change.
     * @apiSuccessExample Success-Response:
     * HTTP/1.1 200 OK {
     *  "status": true,
     *   "response": {
     *       "order_id": 62,
     *       "date_add": "2019-01-14 13:21:02"
     *   },
     *   "version": 1
     * }
     *
     */


    public function addOrder()
    {
        $customer_id = $this->intParam('customer_id');
        $customerShop = Db::getInstance()->getValue('SELECT `id_shop` FROM `' . _DB_PREFIX_ . 'customer` WHERE `id_customer` = ' . $customer_id);
        if ($customer_id < 1 || $customerShop === false || !in_array((int)$customerShop, ApimoduleAuth::shopIds($this->employee), true)) {
            ApimoduleAuth::notFound('Can not found customer with id = ' . $customer_id);
        }
        if (!in_array((int)$this->context->shop->id, ApimoduleAuth::shopIds($this->employee), true)) {
            ApimoduleAuth::notFound('Unknown shop'); // the order is written to the shop of the requested domain
        }
        $delivery_address_id = Address::getFirstCustomerAddressId($customer_id);
        $payment_module_id = $this->intParam('payment_module_id');
        $carrier_id = $this->intParam('carrier_id');
        $id_order_state = $this->intParam('id_order_state');
//        $products = Tools::getValue('products');
        $products = [
            ['id'=>'3',
                'quantity' =>'1',
            ]
        ];
        $new_cart = new Cart();
        $new_cart->id_customer = $customer_id;
        $new_cart->id_address_delivery = $delivery_address_id;
        $new_cart->id_address_invoice = $delivery_address_id;
        $new_cart->id_lang = (int)Configuration::get('PS_LANG_DEFAULT');
        $new_cart->id_currency = $this->context->currency->id;
        $new_cart->id_carrier = $carrier_id;
        $new_cart->add();

        foreach ($products as $product) {
            $new_cart->updateQty($product['quantity'], $product['id']);
        }

        $order = new Order();
        $order->reference = Order::generateReference();
        $carrier = new Carrier((int)$carrier_id, (int)$new_cart->id_lang);
        $order->id_carrier = (int)$carrier_id;
        $order->setWsShippingNumber($carrier->id_reference);
        $order->id_customer = (int)$new_cart->id_customer;
        $order->id_address_invoice = (int)$delivery_address_id;
        $order->id_address_delivery = (int)$delivery_address_id;
        $order->id_currency = $this->context->currency->id;
        $order->id_lang = (int)$new_cart->id_lang;
        $order->id_cart = (int)$new_cart->id;
        $order->id_shop = (int)$this->context->shop->id;
        $order->id_shop_group = (int)$this->context->shop->id_shop_group;
        $order->secure_key = pSQL($this->context->customer->secure_key);
        $order->current_state = Configuration::get('PS_OS_BANKWIRE');
        $order->module = 'ps_checkpayment';

        $modules = PaymentModule::getInstalledPaymentModules();
        foreach ($modules as $module){
            if ($module['id_module'] == $payment_module_id) {
                $payment_module = Module::getInstanceByName($module['name']);
                $order->payment = $payment_module->displayName;
            }
        }

        $order->recyclable = $new_cart->recyclable;
        $order->gift = (int)$new_cart->gift;
        $order->gift_message = $new_cart->gift_message;
        $order->mobile_theme = $new_cart->mobile_theme;
        $order->conversion_rate = $this->context->currency->conversion_rate;
        $order->total_paid_tax_excl = (float)Tools::ps_round(
            $new_cart->getOrderTotal(
                false,
                Cart::BOTH,
                $new_cart->getProducts(),
                $carrier_id
            ),
            _PS_PRICE_COMPUTE_PRECISION_
        );
        $order->total_paid_tax_incl = (float)Tools::ps_round(
            $new_cart->getOrderTotal(
                true,
                Cart::BOTH,
                $new_cart->getProducts(),
                $carrier_id
            ),
            _PS_PRICE_COMPUTE_PRECISION_
        );
        $order->total_paid_real = (float)$new_cart->getOrderTotal(
            false,
            Cart::ONLY_PRODUCTS,
            $new_cart->getProducts(),
            $carrier_id
        );

        $order->total_paid = (float)$new_cart->getOrderTotal(
            false,
            Cart::ONLY_PRODUCTS,
            $new_cart->getProducts(),
            $carrier_id
        );
        $order->total_products = (float)$new_cart->getOrderTotal(
            false,
            Cart::ONLY_PRODUCTS,
            $new_cart->getProducts(),
            $carrier_id
        );

        $order->total_products_wt = (float)$new_cart->getOrderTotal(
            true,
            Cart::ONLY_PRODUCTS,
            $new_cart->getProducts(),
            $carrier_id
        );

        $order->save();

        $order_detail = new OrderDetail(null, null, $this->context);
        $order_detail->createList(
            $order,
            $this->context->cart,
            $id_order_state,
            $new_cart->getProducts(),
            0,
            true,
            (int)1
        );

        if (!is_null($carrier)) {
            $order_carrier = new OrderCarrier();
            $order_carrier->id_order = (int)$order->id;
            $order_carrier->id_carrier = (int)$carrier_id;
            $order_carrier->weight = (float)$order->getTotalWeight();
            $order_carrier->shipping_cost_tax_excl = (float)$order->total_shipping_tax_excl;
            $order_carrier->shipping_cost_tax_incl = (float)$order->total_shipping_tax_incl;
            $order_carrier->add();
        }

        $order_history = new OrderHistory();
        $order_history->id_order = (int)$order->id;
        $order_history->changeIdOrderState(Configuration::get('PS_OS_PREPARATION'), (int)$order->id);
        $order_history->addWithemail();

        if (version_compare(_PS_VERSION_, '1.8', '<=')) {
            $this->return['response']['order_id'] = $order['id'];
            $this->return['response']['date_add'] = $order['date_add'];
        }else{
            $this->return['response']['order_id'] = $order->id;
            $this->return['response']['date_add'] = $order->date_add;
        }
        $this->return['status'] = true;
        $this->return['version'] = $this->API_VERSION;

        header('Content-Type: application/json');
        die(json_encode( $this->return));

    }

    /**
     * @api {get} index.php?action=payment_methods&fc=module&module=apimodule&controller=orders  getOrdersPaymentMethod
     * @apiName get Orders Payment Method
     * @apiGroup Orders
     *
     * @apiParam {Token} token your unique token.
     *
     * @apiSuccess {Number} version  Current API version.
     * @apiSuccess {Array} response array payment method.
     * @apiSuccess {String}    response.id                    id Payment Method.
     * @apiSuccess {String}    response.name                  Name Payment Method.
     * @apiSuccess {String}    response.dispay_name           Display Name Payment Method.
     *
     * @apiSuccessExample Success-Response:
     *     HTTP/1.1 200 OK
     *   {
     *       "status": true,
     *       "response": [
     *              {
     *                  "id": "14",
     *                  "name": "ps_checkpayment",
     *                  "dispay_name": "Payments by check"
     *              },
     *              {
     *                  "id": "35",
     *                  "name": "ps_wirepayment",
     *                  "dispay_name": "Bank transfer"
     *              },
     *              {
     *                  "id": "84",
     *                  "name": "braintreepaymentpro17",
     *                  "dispay_name": "Braintree payment"
     *              }
     *       ],
     *       "version": 2
     *   }
     *
     */
    public function getOrdersPaymentMethod()
    {

        $context = Context::getContext();

        $modules = PaymentModule::getInstalledPaymentModules();
        $paymentMethod = [];
        foreach ($modules as $module){
            $payment_module = Module::getInstanceByName($module['name']);
            $paymentMethod[] = [
                'id' => $module['id_module'],
                'name' => $module['name'],
                'dispay_name' => $payment_module->displayName
            ];
        }

        $this->return['status'] = true;
        $this->return['response'] = $paymentMethod;
        $this->return['version'] = $this->API_VERSION;

        header('Content-Type: application/json');
        die(json_encode($this->return));
    }

    /**
     * @api {get} index.php?action=shipping_methods&fc=module&module=apimodule&controller=orders  getOrdersShippingMethod
     * @apiName get Orders Shipping Method
     * @apiGroup Orders
     *
     * @apiParam {Token} token your unique token.
     *
     * @apiSuccess {Number} version  Current API version.
     * @apiSuccess {Array} response array shipping method.
     * @apiSuccess {String}    response.id                  Id Shipping Method.
     * @apiSuccess {String}    response.name           Display Name Shipping Method.
     *
     * @apiSuccessExample Success-Response:
     *     HTTP/1.1 200 OK
     *   {
     *       "status": true,
     *       "response": [
     *               {
     *               "id": "1",
     *               "name": "presta"
     *               },
     *               {
     *               "id": "2",
     *               "name": "My carrier"
     *               },
     *               {
     *               "id": "3",
     *               "name": "My cheap carrier"
     *               },
     *               {
     *               "id": "4",
     *               "name": "My light carrier"
     *               },
     *       ],
     *       "version": 2
     *   }
     *
     */
    public function getOrdersShippingMethod()
    {
        $context = Context::getContext();


        $carriers = Carrier::getCarriers(
            $context->language->id,
            true,
            false,
            null,
            null,
            Carrier::ALL_CARRIERS
        );

        $availableCarriers = array();
        foreach ($carriers as $carrier) {
            if ($carrier['active'] == '1') {

                $availableCarriers[] = [
                    'id'=>$carrier['id_carrier'],
                    'name' => $carrier['name'],
                ];
            }
        }
        $this->return['status'] = true;
        $this->return['response'] = $availableCarriers;
        $this->return['version'] = $this->API_VERSION;

        header('Content-Type: application/json');
        die(json_encode($this->return));
    }
}
