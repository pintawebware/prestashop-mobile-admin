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

include 'http_build_url.php';

/**
 * @since 1.5.0
 */
require_once _PS_MODULE_DIR_ . 'apimodule/classes/ApimoduleAuth.php';

class ApimoduleProductsModuleFrontController extends ModuleFrontController
{
    public $ssl = true;
    public $display_column_left = false;
    public $header = false;
    public $errors = [];
    public $API_VERSION = 2.0;
        private $employee;
    public $return = [];


    /**
     * @see FrontController::initContent()
     */
    public function initContent()
    {
        $this->return['status'] = false;
                $action = Tools::getValue('action');
        if (is_string($action) && $action !== '' && $this->authorize($action)) {
            switch ($action) {
                case 'products':
                    $this->products();
                    break;
                case 'getproductbyid':
                    $this->getProductById();
                    break;
                case 'setquantity':
                    $this->setQuantity();
                    break;
                case 'updateproduct':
                    $this->updateProduct();
                    break;
                case 'getoptions':
                    $this->getOptions();
                    break;
                case 'mainimage':
                    $this->mainImage();
                    break;
                case 'deleteimage':
                    $this->deleteImage();
                    break;
                case 'getcategories':
                    $this->getCategoriesList();
                    break;
                case 'createproduct':
                    $this->createProduct();
                    break;
            }
        }
        if (empty($this->return['status']) && empty($this->return['error'])) {
            ApimoduleAuth::fail('unknown_action', 'No action');
        }
        header('Content-Type: application/json');
        die(json_encode($this->return));
    }

    /**
     * @api {get} index.php?action=products&fc=module&module=apimodule&controller=products  getProductsList
     * @apiName getProductsList
     * @apiGroup All
     *
     * @apiParam {Token} token your unique token.
     * @apiParam {Number} page number of the page.
     * @apiParam {Number} limit limit of the orders for the page.
     * @apiParam {String} name name of the product for search.
     *
     * @apiSuccess {Array[]}   response                              Array with content response.
     * @apiSuccess {Number}    version                               Current API version.
     * @apiSuccess {Bool}      status                                Response status.
     *
     * @apiSuccess {Array[]}   response.products                     Array of products.
     * @apiSuccess {String}    response.products.product_id          ID of the product.
     * @apiSuccess {String}    response.products.vendor_code         Vendor code of the product.
     * @apiSuccess {String}    response.products.name                Name of the product.
     * @apiSuccess {String}    response.products.currency_code       Default currency of the shop.
     * @apiSuccess {String}    response.products.price               Price of the product.
     * @apiSuccess {String}    response.products.quantity            Actual quantity of the product.
     * @apiSuccess {String}    response.products.image               Url to the product image.
     * @apiSuccess {String}    response.products.category            The category to which the product belongs.
     *
     * @apiSuccessExample Success-Response:
     * HTTP/1.1 200 OK {
     *   "status": true,
     *   "errors": [],
     *   "response": {
     *       "products": [
     *           {
     *               "product_id": "9",
     *               "vendor_code": "demo_3",
     *               "quantity": "3333",
     *               "image": "",
     *               "price": "255.00",
     *               "name": "Printed%20Dress",
     *               "category": "Главная",
     *               "currency_code": "UAH"
     *           },
     *           {
     *               "product_id": "7",
     *               "vendor_code": "",
     *               "quantity": "12",
     *               "image": "http://prestashop1721.pixy.pro/img/p/2/0/20.jpg",
     *               "price": "123.00",
     *               "name": "quantity",
     *               "category": "Summer Dresses",
     *               "currency_code": "UAH"
     *           }
     *       ]
     *   },
     *   "version": 2
     * }
     * @apiErrorExample Error-Response:
     * {
     *      "Error" : "Not one product not found",
     *      "version": 1.0,
     *      "Status" : false
     * }
     *
     *
     */

    public function products()
    {

        $return = [];
        $data = [];
        $return['status'] = false;
        $return['errors'] = [];
                $page = $this->intParam('page');
        $limit = $this->intParam('limit');
        $name = $this->strParam('name');

        if ($page > 0 && $limit > 0) {
            $page = ($page - 1) * $limit;
        } else {
            $page = 0;
            $limit = 10;
        }
        $to_response = [];
        $id_lang = $this->context->language->id;
        if (empty($name)) {
                        $products = $this->getScopedProducts($page, $limit);
            if (count($products) > 0) {
                foreach ($products as $product) {
                    $data['product_id'] = $product['id_product'];
                    $data['vendor_code'] = $product['reference'];
                    $data['quantity'] = $this->stockQty($product['id_product']);

                    $image = Image::getCover($product['id_product']);
                    if (!empty($image['id_image'])) {
                        if (method_exists("ImageType", "getFormattedName")) {
                            $image_type = ImageType::getFormattedName('home');
                        } else {
                            $image_type = 'home_' . 'default';
                        }
                        $link = $this->context->link->getImageLink(
                            $product['link_rewrite'],
                            $image['id_image'],
                            $image_type
                        );
                        $data['image'] = $this->normalizeImageUrl($link);
                    } else {
                        $data['image'] = '';
                    }

                    $data['price'] = number_format($product['price'], 2, '.', '');
                    $data['name'] = $product['name'];
                    $category = new Category((int)$product['id_category_default'], (int)$this->context->language->id);
                    if ($category->name) {
                        $data['category'] = $category->name;
                    } else {
                        $categories = $this->getCategoriesByProduct($product['id_product']);
                        if (!empty($categories)) {
                            $data['category'] = $categories[0]['name'];
                        } else {
                            $data['category'] = '';
                        }
                    }

                    // global $currency;
                    $context = Context::getContext();
                    $currency = $context->currency;
                    $data['currency_code'] = $currency->iso_code;
                    $to_response[] = $data;
                }
            }
        } else {
            $products = $this->getProductsList($page, $limit, $name);
            if (method_exists("ImageType", "getFormattedName")) {
                $image_type = ImageType::getFormattedName('home');
            } else {
                $image_type = 'home_' . 'default';
            }
            foreach ($products as $product) {
                $data['product_id'] = $product['id_product'];
                $data['vendor_code'] = $product['reference'];
                $data['quantity'] = $product['quantity'];

                $p = new Product($product['id_product']);
                $image = Image::getCover($p->id);

                $linkObj = new Link();

                if (is_array($p->link_rewrite)) {
                    $i = 0;
                    while (empty($p->link_rewrite[$i])) {
                        $i++;
                    }
                    $type = $p->link_rewrite[$i];
                } else {
                    $type = $p->link_rewrite;
                }
                $imagePath = $linkObj->getImageLink(
                    $type,
                    $image['id_image'],
                    $image_type
                );

                $data['image'] = $this->normalizeImageUrl($imagePath);

                $data['price'] = number_format($product['price'], 2, '.', '');
                $data['name'] = $product['name'];
                $category = new Category((int)$product['id_category_default'], (int)$this->context->language->id);
                $data['category'] = $category->name;

                // global $currency;
                $context = Context::getContext();
                $currency = $context->currency;
                $data['currency_code'] = $currency->iso_code;
                $to_response[] = $data;
            }
        }
        if (!count($return['errors'])) {
            $return['status'] = true;
            $return['response']['products'] = $to_response;
        }
        $return['version'] = $this->API_VERSION;


        header('Content-Type: application/json');
        die(json_encode($return));
    }


    /**
     * @api {get} index.php?action=getproductbyid&fc=module&module=apimodule&controller=products  getProductInfo
     * @apiName getProductInfo
     * @apiGroup All
     *
     * @apiParam {Token} token your unique token.
     * @apiParam {Number} product_id unique product ID.
     *
     * @apiSuccess {Array[]}  response                          Array with content response.
     * @apiSuccess {Number}   version                           Current API version.
     * @apiSuccess {Bool}     status                            Response status.
     *
     * @apiSuccess {Array[]}  response                          Array with content response.
     * @apiSuccess {Number}   version                           Current API version.
     * @apiSuccess {Bool}     status                            Response status.
     *
     * @apiSuccess {String}   response.product_id               ID of the product.
     * @apiSuccess {String}   response.quantity                 Actual quantity of the product.
     * @apiSuccess {String}   response.name                     Name of the product.
     * @apiSuccess {String}   response.description              Detail description of the product.
     * @apiSuccess {String}   response.description_short        Short description of the product.
     * @apiSuccess {String}   response.status_name              Status name ( Enabled / Disabled )
     * @apiSuccess {String}   response.vendor_code              Vendor code of the product.
     * @apiSuccess {String}   response.currency_code            Default currency of the shop.
     * @apiSuccess {String}   response.price                    Price of the product.
     *
     * @apiSuccess {Array[]}  response.categories               Array of the categories of the product.
     * @apiSuccess {String}   response.categories.name          Category name.
     * @apiSuccess {String}   response.categories.category_id   Category id.
     *
     * @apiSuccess {Array[]}  response.options                  Array of the options of the product.
     * @apiSuccess {String}   response.options.option_id        Option id.
     * @apiSuccess {String}   response.options.option_name      Option name.
     * @apiSuccess {String}   response.options.option_value_id  Option value id.
     * @apiSuccess {String}   response.options.option_value_name Option value name.
     * @apiSuccess {String}   response.options.language_id      Language id of options and option values.
     *
     * @apiSuccess {Array[]} response.features  Array of the features of the product
     * @apiSuccess {String} response.features.feature_id    Feature id.
     * @apiSuccess {String} response.features.language_id   Language id of options and option values.
     * @apiSuccess {String} response.features.feature_name  Feature name.
     * @apiSuccess {String} response.features.feature_value_id  Feature value id.
     * @apiSuccess {String} response.features.feature_value_name    Feature value name
     *
     *
     *
     * @apiSuccess {Array[]}  response.images                   Array of the images of the product.
     * @apiSuccess {String}   response.images.image             Image Link.
     * @apiSuccess {Number}   response.images.image_id          Image id. If the image is set as the main
     *                                                          thing then its id (-1)
     *
     * @apiSuccessExample Success-Response:
     *  HTTP/1.1 200 OK  {
     *   "status": true,
     *   "response": {
     *       "images": [
     *           {
     *               "image": "http://prestashop1721.pixy.pro/43-home_default/printed-chiffon-dress.jpg",
     *               "image_id": -1
     *           },
     *           {
     *               "image": "http://prestashop1721.pixy.pro/23-home_default/printed-chiffon-dress.jpg",
     *               "image_id": "23"
     *           }
     *       ],
     *       "product_id": "7",
     *       "vendor_code": "",
     *       "status_name": "Enabled",
     *       "categories": [
     *           {
     *               "category_id": "3",
     *               "name": "Women"
     *           },
     *           {
     *               "category_id": "8",
     *               "name": "Dresses"
     *           },
     *           {
     *               "category_id": "11",
     *               "name": "Summer Dresses"
     *           }
     *       ],
     *       "options": [
     *           [
     *               {
     *                   "option_value_id": "1",
     *                   "option_id": "1",
     *                   "language_id": "1",
     *                   "option_value_name": "S",
     *                   "option_name": "Размер"
     *               },
     *               {
     *                   "option_value_id": "16",
     *                   "option_id": "3",
     *                   "language_id": "1",
     *                   "option_value_name": "Жёлтый",
     *                   "option_name": "Цвет"
     *               }
     *           ],
     *           [
     *               {
     *                   "option_value_id": "2",
     *                   "option_id": "1",
     *                   "language_id": "1",
     *                   "option_value_name": "M",
     *                   "option_name": "Размер"
     *               },
     *               {
     *                   "option_value_id": "16",
     *                   "option_id": "3",
     *                   "language_id": "1",
     *                   "option_value_name": "Жёлтый",
     *                   "option_name": "Цвет"
     *               }
     *           ]
     *       ],
     *       "features": [
     *          {
     *              "feature_id": "6",
     *              "language_id": "1",
     *              "feature_name": "Weight",
     *              "feature_value_id": "18",
     *              "feature_value_name": "1"
     *          },
     *          {
     *              "feature_id": "7",
     *              "language_id": "1",
     *              "feature_name": "Volume",
     *              "feature_value_id": "23",
     *              "feature_value_name": "2"
     *           }
     *        ],
     *              "description": "qwerty",
     *              "quantity": "12",
     *              "price": "123.00",
     *              "name": "quantity",
     *              "currency_code": "UAH"
     *          },
     *   "version": 2
     * }
     * @apiErrorExample Error-Response:
     * {
     *      "Error" : "Can not found product with id = 10",
     *      "version": 1.0,
     *      "Status" : false
     * }
     */


    public function getProductById()
    {
        $data = [];
        $return = [];
        $return['status'] = false;
        $return['error'] = '';
                $product_id = $this->intParam('product_id');
        $this->requireProduct($product_id);
        $id_lang = $this->context->language->id;
        $product = new Product($product_id, false, $id_lang);

        if ($product->id !== null) {
            $data['images'] = [];
            $data['product_id'] = (string)$product->id;
            $data['vendor_code'] = $product->reference;
//                $data['status'] = $product->condition;
            $data['status_name'] = ($product->active) ? "Enabled" : "Disabled";
//                $category = new Category((int)$product->id_category_default, (int)$this->context->language->id);
            $categories = $this->getCategoriesByProduct($product_id);
//                $data['categories'] = $category->name;
            $data['categories'] = $categories;
            $options = $this->getOptionsByProduct($product_id);
            $data['options'] = $options;
            $features = $this->getFeaturesByProduct($product_id);
            $data['features'] = $features;
            $data['description'] = $product->description ? $product->description : "";
            $data['description_short'] = $product->description_short ? $product->description_short : "";
            $data['quantity'] = $this->stockQty($product->id);
            $images = $product->getImages($id_lang);
            if (count($images) > 0) {
                if (method_exists("ImageType", "getFormattedName")) {
                    $image_type = ImageType::getFormattedName('home');
                } else {
                    $image_type = 'home_' . 'default';
                }
                foreach ($images as $image) {
                    $tmp = [];
                    $linkObj = new Link();
                    $link = $linkObj->getImageLink(
                        $product->link_rewrite,
                        $image['id_image'],
                        $image_type
                    );
                    $tmp['image'] = $this->normalizeImageUrl($link);
                    if ($image['cover']) {
                        $tmp['image_id'] = -1;
                    } else {
                        $tmp['image_id'] = $image['id_image'];
                    }
                    if ($image['cover']) {
                        array_unshift($data['images'], $tmp);
                    } else {
                        $data['images'][] = $tmp;
                    }
                }
                $cover = Image::getCover($product_id);
                if (!$cover) {
                    $tmp = [];
                    $tmp['image_id'] = -1;
                    $tmp['image'] = '';
                    array_unshift($data['images'], $tmp);
                }
            } else {
                $tmp = [];
                $tmp['image_id'] = -1;
                $tmp['image'] = "";
                $data['images'][] = $tmp;
            }

            $data['price'] = number_format($product->price, 2, '.', '');
            $data['name'] = $product->name;
            //  global $currency;
            $context = Context::getContext();
            $currency = $context->currency;
            $data['currency_code'] = $currency->iso_code;
        } else {
            $return['error'] = 'Can non fid product with id = ' . $product_id;
        }

        if ($return['error'] == '') {
            unset($return['error']);
            $return['status'] = true;
            $return['response'] = $data;
        }
        $return['version'] = $this->API_VERSION;


        header('Content-Type: application/json');
        die(json_encode($return));
    }

    private function getCategoriesByProduct($id)
    {
        $product = (int)$id;
        $id_lang = $this->context->language->id;

        $sql = "SELECT c.id_category AS category_id, cl.name 
                    FROM " . _DB_PREFIX_ . "category_product AS cp 
                    INNER JOIN " . _DB_PREFIX_ . "category c ON cp.id_category = c.id_category 
                    INNER JOIN " . _DB_PREFIX_ . "category_lang cl ON c.id_category = cl.id_category 
                    WHERE cp.id_product =  $product 
                    AND id_lang = " . $id_lang .
            " AND cp.id_category <> 1 
                    AND cp.id_category <> 2";
        $results = Db::getInstance()->ExecuteS($sql);
        return $results;
    }

    private function getOptionsByProduct($id)
    {
        $product_id = (int)$id;
        $id_lang = $this->context->language->id;

        $id_product_attribute_query = "SELECT pa.id_product_attribute 
                                       FROM " . _DB_PREFIX_ . "product_attribute pa 
                                       WHERE pa.id_product = $product_id";

        $id_product_attribute_result = Db::getInstance()->ExecuteS($id_product_attribute_query);

        $results = array();

        foreach ($id_product_attribute_result as $field) {
            $id_product_attribute = $field['id_product_attribute'];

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

            if(count($id_attribute_result) > 0){
                $results[] = $id_attribute_result;
            }
        }

        return $results;
    }

    private function getFeaturesByProduct($id)
    {
        $product_id = (int)$id;
        $id_lang = $this->context->language->id;

        $id_product_feature_query = "SELECT pf.id_feature
                                       FROM " . _DB_PREFIX_ . "feature_product pf 
                                       WHERE pf.id_product = $product_id";

        $id_product_feature_result = Db::getInstance()->ExecuteS($id_product_feature_query);

        $result = array();

        foreach ($id_product_feature_result as $field) {
            $id_product_feature = $field['id_feature'];

            $id_feature_query = "SELECT " . _DB_PREFIX_ . "feature.id_feature feature_id,
                                " . _DB_PREFIX_ . "feature_lang.id_lang language_id ,
                                " . _DB_PREFIX_ . "feature_lang.name feature_name,
                                " . _DB_PREFIX_ . "feature_value_lang.id_feature_value feature_value_id,
                                " . _DB_PREFIX_ . "feature_value_lang.value feature_value_name

                                FROM " . _DB_PREFIX_ . "feature, " . _DB_PREFIX_ . "feature_lang, " .
                _DB_PREFIX_ . "feature_product," .
                _DB_PREFIX_ . "feature_value, " . _DB_PREFIX_ . "feature_value_lang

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
                                AND " . _DB_PREFIX_ . "feature_product.id_product = " . (int)$id_product_feature;
            $id_feature_result = Db::getInstance()->ExecuteS($id_feature_query);

            $result[] = $id_feature_result;
        }

        return $result;
    }

    public function getProductsList($page, $limit, $name = '')
    {
        $id_lang = $this->context->language->id;

                $id_lang = (int)$id_lang;
        $sql = "SELECT p.id_product, p.reference, p.quantity,  p.price, pl.name, p.id_category_default 
                    FROM " . _DB_PREFIX_ . "product AS p 
                    INNER JOIN " . _DB_PREFIX_ . "product_shop ps ON (ps.id_product = p.id_product AND ps.id_shop = (
                        SELECT MIN(ps2.id_shop) FROM " . _DB_PREFIX_ . "product_shop ps2 WHERE ps2.id_product = p.id_product AND ps2.id_shop IN (" . $this->shopList() . ")))
                    LEFT JOIN " . _DB_PREFIX_ . "product_lang pl ON p.id_product = pl.id_product AND pl.id_shop = ps.id_shop 
                    WHERE pl.id_lang = " . $id_lang;
        if ($name != '') {
            $name = pSQL($name, true);
            $sql .= " AND (pl.name LIKE '%" . $name . "%' OR p.reference LIKE '%" . $name . "%')";
        }
        $sql .= " LIMIT " . (int)$limit . " OFFSET " . (int)$page;

        $results = Db::getInstance()->ExecuteS($sql);

        return $results;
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

    private function shopList()
    {
        return implode(',', ApimoduleAuth::shopIds($this->employee));
    }

    /** Product exists in at least one of the employee's shops. */
    private function productAllowed($id)
    {
        return (int)$id > 0 && (bool)Db::getInstance()->getValue('SELECT 1 FROM `' . _DB_PREFIX_ . 'product_shop` WHERE `id_product` = ' . (int)$id
            . ' AND `id_shop` IN (' . $this->shopList() . ')');
    }

    private function requireProduct($id)
    {
        if (!$this->productAllowed($id)) {
            ApimoduleAuth::notFound('Can not found product with id = ' . (int)$id);
        }
    }

    /** Writes go through the context shop: it has to be one the employee manages. */
    private function requireContextShop()
    {
        if (!in_array((int)$this->context->shop->id, ApimoduleAuth::shopIds($this->employee), true)) {
            ApimoduleAuth::fail('forbidden', 'This shop is not available to your employee profile.');
        }
    }

    private function stockQty($idProduct)
    {
        $row = Db::getInstance()->getRow('SELECT SUM(`quantity`) AS quantity FROM `' . _DB_PREFIX_ . 'stock_available` WHERE `id_product` = ' . (int)$idProduct
            . ' AND `id_product_attribute` = 0 AND (`id_shop` IN (' . $this->shopList() . ') OR `id_shop` = 0)');
        return $row ? $row['quantity'] : null;
    }

    /** Same columns as Product::getProducts(), limited to the employee's shops (one row per product). */
    private function getScopedProducts($offset, $limit)
    {
        $id_lang = (int)$this->context->language->id;
        $shops = $this->shopList();
        return Db::getInstance()->executeS('SELECT p.`id_product`, p.`reference`, ps.`price`, ps.`id_category_default`, pl.`name`, pl.`link_rewrite`
            FROM `' . _DB_PREFIX_ . 'product` p
            INNER JOIN `' . _DB_PREFIX_ . 'product_shop` ps ON (ps.`id_product` = p.`id_product` AND ps.`id_shop` = (
                SELECT MIN(ps2.`id_shop`) FROM `' . _DB_PREFIX_ . 'product_shop` ps2 WHERE ps2.`id_product` = p.`id_product` AND ps2.`id_shop` IN (' . $shops . ')))
            LEFT JOIN `' . _DB_PREFIX_ . 'product_lang` pl ON (pl.`id_product` = p.`id_product` AND pl.`id_lang` = ' . $id_lang . ' AND pl.`id_shop` = ps.`id_shop`)
            ORDER BY p.`id_product` DESC LIMIT ' . (int)$limit . ' OFFSET ' . (int)$offset);
    }

    private function authorize($action)
    {
        $rights = array('setquantity' => 'edit', 'updateproduct' => 'edit', 'mainimage' => 'edit', 'deleteimage' => 'edit', 'createproduct' => 'add');
        $this->employee = ApimoduleAuth::guard('AdminProducts', isset($rights[$action]) ? $rights[$action] : 'view');
        return true;
    }


    /**
     * @api {post} index.php?action=updateproduct&fc=module&module=apimodule&controller=products  updateProduct
     * @apiName updateProduct
     * @apiGroup All
     *
     * @apiParam {Token}  token                          Your unique token.
     * @apiParam {Number} product_id                     ID of the product.
     * @apiParam {String} vendor_code                    Vendor code of the product.
     * @apiParam {String} name                           Name of the product.
     * @apiParam {Number} quantity                       Actual quantity of the product.
     * @apiParam {Number} price                          Price of the product.
     * @apiParam {String} description                    Detail description of the product.
     * @apiParam {String} description_short              Short description of the product.
     * @apiParam {Number} categories                     Array of categories of the product.
     * @apiParam {Number} status                         Status of the product.
     * @apiParam {Array[File]}  image                   Array of the images of the product.
     * @apiParam {Array}  options                        Array of the product options.
     * @apiParam {Array}  options.option_value_ids       Array of combination of option_value_ids.
     * @apiParam {Array}  features                       Array of combination id_feature id_feature_value (key => value)
     *
     * @apiSuccess {Array[]}  response                   Array with content response.
     * @apiSuccess {Number}   version                    Current API version.
     * @apiSuccess {Bool}     status                     Response status.
     *
     * @apiSuccess {String}   response.product_id        Unique product ID.
     *
     * @apiSuccess {Array[]}  response.images            Array images of the product.
     * @apiSuccess {String}   response.images.image      Link image.
     * @apiSuccess {Number}   response.images.image_id   Image id.
     *
     * @apiSuccessExample Success-Response:
     *     HTTP/1.1 200 OK
     * {
     *   "Response":
     *   {
     *       "product_id" : "1",
     *       "images": [
     *               {
     *                   "image": "http://site-url/image/catalog/demo/htc_iPhone_1.jpg",
     *                   "image_id": -1
     *               },
     *               {
     *                   "image": "http://site-url/image/catalog/demo/htc_iPhone_1.jp",
     *                   "image_id": "5"
     *               },
     *               {
     *                   "image": "http://site-url/image/catalog/demo/htc_iPhone_1.jp",
     *                   "image_id": "6"
     *               }
     *          ]
     *   },
     *   "Status" : true,
     *   "version": 1.0
     * }
     * @apiErrorExample Error-Response:
     * {
     *      "Error" : "Can not found product with id = 10",
     *      "version": 1.0,
     *      "Status" : false
     * }
     *
     *
     */

        public function createProduct()
    {
        $this->updateProduct(true);
    }

    public function updateProduct($create = false)
    {
        $return = [];
        $return['status'] = false;
        $productId = $create ? 0 : $this->intParam('product_id');
        if (!$create && $productId < 1 && $this->strParam('product_id') !== '' && $this->strParam('product_id') !== '0') {
            ApimoduleAuth::fail('bad_request', 'product_id must be a number'); // a mistyped id must not create a product
        }
        $quantity = (int)$this->strParam('quantity');
        $name = $this->strParam('name');
        $price = (float)$this->strParam('price');
        $desc = $this->strParam('description');
        $descShort = $this->strParam('description_short');
        $reference = $this->strParam('vendor_code');
        $categories = !empty($_REQUEST['categories']) && is_array($_REQUEST['categories']) ? array_values($_REQUEST['categories']) : null;
        $options = null;
        if (!empty($_REQUEST['options']) && is_array($_REQUEST['options'])) {
            $options = array();
            foreach ($_REQUEST['options'] as $o) {
                $options[] = is_array($o) ? $o : '';
            }
        }
        $features = !empty($_REQUEST['features']) && is_array($_REQUEST['features']) ? $_REQUEST['features'] : null;
        $status = filter_var($this->strParam('status'), FILTER_VALIDATE_BOOLEAN);
        $this->requireContextShop();
        if ($productId == 0) {
            if (!ApimoduleAuth::can($this->employee, ApimoduleAuth::TAB_PRODUCTS, 'add')) {
                ApimoduleAuth::fail('forbidden', 'Your employee profile has no permission for this action.');
            }
        } else {
            $this->requireProduct($productId);
        }


        $id_lang = $this->context->language->id;
        if ($productId == 0) {
            $product = new Product(null, false, $id_lang);
        } else {
            $product = new Product($productId, false, $id_lang);
        }

        if ($product->id !== null || $productId == 0) {
            if ($productId == 0) {
                $languages = Language::getLanguages();
                foreach ($languages as $lang) {
                    $product->name[$lang['id_lang']] = $name;
                    $product->link_rewrite[$lang['id_lang']] = Tools::str2url($name);
                    $product->description[$lang['id_lang']] = $desc;
                    $product->description_short[$lang['id_lang']] = $descShort;
                }
            }
            $product->reference = $reference;
//            $product->quantity = (int)$quantity;
//            StockAvailable::setQuantity($product->id, null, (int)$quantity);
            if ($name) {
                $product->name = $name;
            }
            $product->price = $price;
            if ($desc) {
                $product->description = $desc;
            }
            if ($descShort) {
                $product->description_short = $descShort;
            }
                        if (isset($categories[0]) && (int)$categories[0] > 0) {
                $product->id_category_default = (int)$categories[0];
            }


//            $product->id_category_default = $categoryId;
            $product->active = $status;
            try {
                $product->save();
                        } catch (Exception $e) {
                $return['error'] = 'Could not save product';
                $return['version'] = $this->API_VERSION;
                $return['status'] = false;
                header('Content-Type: application/json');
                die(json_encode($return));
            }
            if (!empty($categories)) {
                $this->updateProductCategories($product->id, $categories);
            }
            if (!empty($options)) {
                $this->updateProductOptions($product->id, $options, $quantity);
            }
            if (!empty($features)) {
                $this->updateProductFeatures($product->id, $features);
            }
            Db::getInstance()->update(
                'stock_available',
                [
                    'quantity' => (int)$quantity
                ],
                                'id_product = ' . (int)$product->id . ' AND (id_shop IN (' . $this->shopList() . ') OR id_shop = 0)'
            );

                        {
                $imagesCounter = 0;

                foreach ($this->uploadedImages() as $imageUrl) {
                    $copy = false;
                    $image = new Image();
                    $image->id_product = $product->id;
                    $image->position = Image::getHighestPosition($product->id) + 1;

                    if (($image->validateFields(false, true)) === true &&
                        ($image->validateFieldsLang(false, true)) === true && $image->add()) {
                        $copy = version_compare(_PS_VERSION_, '1.7', '<')
                            ? self::copyImgOld($product->id, $image->id, $imageUrl, 'products')
                            : self::copyImg($product->id, $image->id, $imageUrl, 'products', true);

                        if (!$copy) {
                            $image->delete();
                        }
                    }
                                        if ($copy && !$productId && !$imagesCounter) {
                        $image->cover = 1;
                        $image->save();
                        $product->setCoverWs($image->id);
                        $product->save();
                        $imagesCounter = 1;
                    }
                }
            }
            $data = [];
            $images = $product->getImages($id_lang);
            $data['images'] = [];
            if (count($images) > 0) {
                if (method_exists("ImageType", "getFormattedName")) {
                    $image_type = ImageType::getFormattedName('home');
                } else {
                    $image_type = 'home_' . 'default';
                }
                foreach ($images as $image) {
                    $tmp = [];
                    $linkObj = new Link();
                    $link = $linkObj->getImageLink(
                        $product->name,
                        $image['id_image'],
                        $image_type
                    );
                    $tmp['image'] = $this->normalizeImageUrl($link);
                    if ($image['cover']) {
                        $tmp['image_id'] = -1;
                    } else {
                        $tmp['image_id'] = $image['id_image'];
                    }
                    if ($image['cover']) {
                        array_unshift($data['images'], $tmp);
                    } else {
                        $data['images'][] = $tmp;
                    }
                }
                $cover = Image::getCover($product->id);
                if (!$cover) {
                    $tmp = [];
                    $tmp['image_id'] = -1;
                    $tmp['image'] = '';
                    array_unshift($data['images'], $tmp);
                }
            } else {
                $tmp = [];
                $tmp['image_id'] = -1;
                $tmp['image'] = "";
                $data['images'][] = $tmp;
            }

            $return['version'] = $this->API_VERSION;
            $return['status'] = true;
            $return['response']['product_id'] = $product->id;
            $return['response']['images'] = $data['images'];
        }
        header('Content-Type: application/json');
        die(json_encode($return));
    }

        /**
     * Temp paths of the valid files of $_FILES['image'] (single or array form): real HTTP uploads, no PHP upload error,
     * <= 20 MB, gif / jpeg / png (webp when PHP knows it) by content. The client file name is never used.
     */
    private function uploadedImages()
    {
        $out = array();
        if (empty($_FILES['image']) || !is_array($_FILES['image'])) {
            return $out;
        }
        $f = $_FILES['image'];
        if (!isset($f['tmp_name'], $f['error'], $f['size'])) {
            return $out;
        }
        $allowed = array(IMAGETYPE_GIF, IMAGETYPE_JPEG, IMAGETYPE_PNG);
        if (defined('IMAGETYPE_WEBP')) {
            $allowed[] = IMAGETYPE_WEBP;
        }
        $err = (array)$f['error'];
        $size = (array)$f['size'];
        foreach ((array)$f['tmp_name'] as $k => $path) {
            if (count($out) >= 20) {
                break;
            }
            if (!is_string($path) || $path === '' || !isset($err[$k], $size[$k]) || is_array($err[$k]) || (int)$err[$k] !== UPLOAD_ERR_OK) {
                continue;
            }
            if (!is_uploaded_file($path) || (int)$size[$k] > 20 * 1024 * 1024 || filesize($path) > 20 * 1024 * 1024) {
                continue;
            }
            $info = function_exists('exif_imagetype') ? @exif_imagetype($path) : (($i = @getimagesize($path)) ? $i[2] : false); // ext-exif is optional
            if (!in_array($info, $allowed, true)) {
                continue;
            }
            $out[] = $path;
        }
        return $out;
    }

    public function setQuantity()
    {
        $productId = $this->intParam('product_id');
        $q = $this->strParam('quantity');
        $this->requireProduct($productId);
        $this->requireContextShop();
        if ($q === '' || !preg_match('/^-?\d+$/', $q)) {
            $this->return = ['status' => false, 'error' => 'You have not specified quantity', 'version' => $this->API_VERSION];
        } else {
            StockAvailable::setQuantity($productId, 0, (int)$q);
            $this->return = ['status' => true, 'version' => $this->API_VERSION];
        }
        header('Content-Type: application/json');
        die(json_encode($this->return));
    }

    public function updateProductCategories($productId, $categories)
    {
        if ($productId) {
            $id = (int)$productId;
            if (is_array($categories)) {
                $delete = "DELETE FROM `" . _DB_PREFIX_ . "category_product` "
                    . "WHERE id_product = $id ";
                Db::getInstance()->execute($delete);
                $pos = Db::getInstance()->ExecuteS("SELECT MAX(position) AS pos 
                    from " . _DB_PREFIX_ . "category_product WHERE id_product = $id");
                $pos = $pos[0]['pos'];
                foreach ($categories as $category) {
                    $pos++;
                    $category = (int)$category;
                    Db::getInstance()->insert('category_product', [
                        'id_category' => $category,
                        'id_product' => $id,
                        'position' => $pos
                    ]);
                }
            }
        }
    }

    public function updateProductOptions($productId, $options, $quantity)
    {
        if ($productId) {
            $product_id = (int)$productId;

            $delete_query = "DELETE pac, pa, pas, psa
                             FROM   " . _DB_PREFIX_ . "product_attribute pa
                             LEFT JOIN   " . _DB_PREFIX_ . "product_attribute_combination pac 
                               ON   pa.id_product_attribute = pac.id_product_attribute
                             LEFT JOIN   " . _DB_PREFIX_ . "product_attribute_shop pas 
                               ON   pas.id_product_attribute = pac.id_product_attribute
                             LEFT JOIN   " . _DB_PREFIX_ . "stock_available psa 
                               ON   psa.id_product_attribute = pac.id_product_attribute
                             WHERE  pa.id_product = $product_id
                               AND  pas.id_product = $product_id";
            Db::getInstance()->execute($delete_query);

            $o = 0;
            foreach ($options as $attribute_ids) {
                if($attribute_ids !== '') {
                    if($o == 0){
                        $id_product_attribute_query = "INSERT INTO " . _DB_PREFIX_ . "product_attribute (id_product, default_on)
                                                VALUES ($product_id, 1)";
                        Db::getInstance()->execute($id_product_attribute_query);
                        $product_attribute_id = Db::getInstance()->Insert_ID();

                        /*
                         * Record the association of the attribute with the product in the shop table.
                         */
                        $product_attribute_shop_query = "INSERT INTO " . _DB_PREFIX_ . "product_attribute_shop (
                          id_product,
                          id_product_attribute,
                          id_shop ,
                          default_on
                        ) VALUES ( " .
                            "'" . (int)$product_id . "'," .
                            "'" . (int)$product_attribute_id . "'," .
                            "'1',
                                1)";
                        Db::getInstance()->execute($product_attribute_shop_query);
                    }else{
                        $id_product_attribute_query = "INSERT INTO " . _DB_PREFIX_ . "product_attribute (id_product)
                                                VALUES ($product_id)";
                        Db::getInstance()->execute($id_product_attribute_query);
                        $product_attribute_id = Db::getInstance()->Insert_ID();

                        /*
                         * Record the association of the attribute with the product in the shop table.
                         */
                        $product_attribute_shop_query = "INSERT INTO " . _DB_PREFIX_ . "product_attribute_shop (
                          id_product,
                          id_product_attribute,
                          id_shop 
                        ) VALUES ( " .
                            "'" . (int)$product_id . "'," .
                            "'" . (int)$product_attribute_id . "'," .
                            "'1')";
                        Db::getInstance()->execute($product_attribute_shop_query);
                    }

                    if((version_compare(_PS_VERSION_, '1.6.1', '>')
                        && version_compare(_PS_VERSION_, '1.7.2', '<'))) {
                        $stock_available_query = "INSERT INTO " . _DB_PREFIX_ . "stock_available ( 
                          id_product, 
                          id_product_attribute, 
                          id_shop, 
                          id_shop_group, 
                          quantity, 
                          depends_on_stock, 
                          out_of_stock 
                        ) VALUES ( " .
                            "'" . (int)$product_id . "'," .
                            "'" . (int)$product_attribute_id . "'," .
                            "'1'," .
                            "'0'," .
                            "'" . (int)$quantity . "'," .
                            "'0'," .
                            "'2')";
                        Db::getInstance()->execute($stock_available_query);
                    }else{
                        $stock_available_query = "INSERT INTO " . _DB_PREFIX_ . "stock_available ( 
                          id_product, 
                          id_product_attribute, 
                          id_shop, 
                          id_shop_group, 
                          quantity, 
                          physical_quantity, 
                          reserved_quantity, 
                          depends_on_stock, 
                          out_of_stock, 
                          location
                        ) VALUES ( " .
                            "'" . (int)$product_id . "'," .
                            "'" . (int)$product_attribute_id . "'," .
                            "'1'," .
                            "'0'," .
                            "'" . (int)$quantity . "'," .
                            "'" . (int)$quantity . "'," .
                            "'0'," .
                            "'0'," .
                            "'2'," .
                            "'')";
                        Db::getInstance()->execute($stock_available_query);

                    }



                    foreach ($attribute_ids as $attribute_id) {
                        /*
                         * Record the association of the attribute with the product in the database.
                         */

                        $product_attribute_combination_query = "INSERT INTO "
                            . _DB_PREFIX_ . "product_attribute_combination (
                          id_attribute,
                          id_product_attribute
                        ) VALUES ( " .
                            "'" . (int)$attribute_id . "'," .
                            "'" . (int)$product_attribute_id . "')";

                        Db::getInstance()->execute($product_attribute_combination_query);
                    }
                }
                $o++;
            }
        }
    }

    public function updateProductFeatures($productId, $features)
    {
        //var_dump($features); var_dump($_REQUEST); die();

        if ($productId) {
            Db::getInstance()->execute('DELETE FROM ' . _DB_PREFIX_ . 'feature_product 
            WHERE id_product=' . (int)$productId);
            //TODO: Add id_feature is exists in DB
            foreach ($features as $feature => $value) {
                                $result = Db::getInstance()->getValue('SELECT id_feature FROM ' . _DB_PREFIX_ . 'feature 
                WHERE id_feature=' . (int)$feature);
                if ($result && !is_array($value)) {
                    $sql = 'INSERT INTO ' . _DB_PREFIX_ . 'feature_product (id_feature, id_product, id_feature_value) 
                    VALUES (' . (int)$feature . ', ' . (int)$productId . ', ' . (int)$value . ')';
                    Db::getInstance()->execute($sql);
                }
            }
        }
    }

    /**
     * @api {post} index.php?action=getoptions&fc=module&module=apimodule&controller=products  getOptions
     * @apiName getOptions
     * @apiGroup All
     *
     * @apiParam {Token}  token                          Your unique token.
     *
     * @apiSuccess {Array[]}  response                   Array with content response.
     * @apiSuccess {Number}   version                    Current API version.
     * @apiSuccess {Bool}     status                     Response status.
     *
     * @apiSuccess {Array[]}  response.attributes    Array with attributes group and attributes.
     * @apiSuccess {String}   response.attributes.attribute_group_id   Attribute group id.
     * @apiSuccess {Number}   response.attributes.attribute_group_name   Attribute group name.
     * @apiSuccess {String}   response.attributes.attribute_id      Attribute id.
     * @apiSuccess {Number}   response.attributes.attribute_name    Attribute name.
     *
     * @apiSuccessExample Success-Response:
     *     HTTP/1.1 200 OK
     * {
     *    "version": 2,
     *    "status": true,
     *    "response": {
     *        "attributes": [
     *            {
     *                "attribute_group_id": "1",
     *                "attribute_group_name": "Size",
     *                "attribute_id": "1",
     *                "attribute_name": "S"
     *            },
     *            {
     *                "attribute_group_id": "1",
     *                "attribute_group_name": "Size",
     *                "attribute_id": "2",
     *                "attribute_name": "M"
     *            },
     *            {
     *                "attribute_group_id": "1",
     *                "attribute_group_name": "Size",
     *                "attribute_id": "3",
     *                "attribute_name": "L"
     *            },
     *            {
     *                "attribute_group_id": "1",
     *                "attribute_group_name": "Size",
     *                "attribute_id": "4",
     *                "attribute_name": "XL"
     *            },
     *            {
     *                "attribute_group_id": "2",
     *                "attribute_group_name": "Color",
     *                "attribute_id": "5",
     *                "attribute_name": "Grey"
     *            },
     *            {
     *                "attribute_group_id": "2",
     *                "attribute_group_name": "Color",
     *                "attribute_id": "6",
     *                "attribute_name": "Taupe"
     *            },
     *            {
     *                "attribute_group_id": "2",
     *                "attribute_group_name": "Color",
     *                "attribute_id": "7",
     *                "attribute_name": "Beige"
     *            }
     *        ]
     *    }
     * }
     * @apiErrorExample Error-Response:
     * {
     *      "error" : "No action",
     *      "Status" : false
     * }
     *
     *
     */
    public function getOptions()
    {
        $id_lang = $this->context->language->id;

        $attrGroupAttrSql = 'SELECT a.id_attribute_group as attribute_group_id, agl.name as attribute_group_name, 
                             a.id_attribute as attribute_id, al.name as attribute_name FROM ' . _DB_PREFIX_ . 'attribute AS a
                             LEFT JOIN ' . _DB_PREFIX_ . 'attribute_lang AS al ON a.id_attribute = al.id_attribute
                             LEFT JOIN ' . _DB_PREFIX_ . 'attribute_group_lang AS agl ON a.id_attribute_group = agl.id_attribute_group
                             WHERE al.id_lang = ' . $id_lang . ' AND agl.id_lang = ' . $id_lang;
        $attrGroupAttrResults = Db::getInstance()->ExecuteS($attrGroupAttrSql);
        $attrGroupAttr = [];
        foreach ($attrGroupAttrResults as $attrGroupAttrResult){
            $attrGroupAttr[] = [
                "attribute_group_id" => $attrGroupAttrResult["attribute_group_id"],
                "attribute_group_name" => $attrGroupAttrResult["attribute_group_name"],
                "attribute_id" => $attrGroupAttrResult["attribute_id"],
                "attribute_name" => $attrGroupAttrResult["attribute_name"]
            ];
        }

        $return = [];
        $return['version'] = $this->API_VERSION;
        $return['status'] = true;
        $return['response']['attributes'] = $attrGroupAttr;

        header('Content-Type: application/json');
        die(json_encode($return));
    }

    /**
     * @api {post} index.php?action=mainimage&fc=module&module=apimodule&controller=products  mainImage
     * @apiName mainImage
     * @apiGroup All
     *
     * @apiParam {Token} token your unique token.
     * @apiParam {Number} image_id main image ID.
     *
     * @apiSuccess {Number} version  Current API version.
     *
     * @apiSuccessExample Success-Response:
     *     HTTP/1.1 200 OK
     * {
     *   "Status" : true,
     *   "version": 1.0
     * }
     * @apiErrorExample Error-Response:
     * {
     *      "Error" : "Could not found image with id = 10",
     *      "version": 1.0,
     *      "Status" : false
     * }
     *
     *
     */

    public function mainImage()
    {
        $return = [];
        $return['status'] = false;
                $imageId = $this->intParam('image_id');
        if ($imageId) {
            $image = new Image($imageId);
            if ($image->id !== null) {
                $this->requireProduct($image->id_product);
            }
            $productId = $image->id_product;
            if ($productId) {
                $id_lang = $this->context->language->id;
                $product = new Product($productId, false, $id_lang);
            }
            if ($image->id !== null) {
                $cover = Image::getCover($productId);
                if ($cover) {
                    Image::deleteCover($productId);
                    $oldImage = new Image($cover['id_image']);
                    $oldImage->cover = null;
                    $oldImage->save();
                }
                $image->cover = 1;
                $image->update();
                $product->setCoverWs($imageId);
                $product->save();


                $return['status'] = true;
                $return['version'] = $this->API_VERSION;
            } else {
                $return['error'] = 'Could not find image with id = ' . $imageId;
            }
        }
        header('Content-Type: application/json');
        die(json_encode($return));
    }

    /**
     * @api {post} index.php?action=deleteimage&fc=module&module=apimodule&controller=products  deleteImage
     * @apiName deleteImage
     * @apiGroup All
     *
     * @apiParam {Token} token your unique token.
     * @apiParam {Number} product_id product ID.
     * @apiParam {Number} image_id image ID.
     *
     * @apiSuccess {Number} version  Current API version.
     *
     * @apiSuccessExample Success-Response:
     *     HTTP/1.1 200 OK
     * {
     *   "Status" : true,
     *   "version": 1.0
     * }
     * @apiErrorExample Error-Response:
     * {
     *      "Error" : "Can not found image with id = 10",
     *      "version": 1.0,
     *      "Status" : false
     * }
     *
     *
     */

    public function deleteImage()
    {
        $return = [];
        $return['status'] = false;
                $imageId = $this->strParam('image_id') === '-1' ? -1 : $this->intParam('image_id');
        $image = new Image(max(0, $imageId));
        if ($image->id !== null) {
            $this->requireProduct($image->id_product);
            $image->delete();
            $return['status'] = true;
            $return['version'] = $this->API_VERSION;
        } elseif ($imageId == -1) {
                        $product_id = $this->intParam('product_id');
            $this->requireProduct($product_id);
            $cover = Image::getCover($product_id);
            if ($cover) {
                $oldImage = new Image($cover['id_image']);
                $oldImage->cover = null;
                $oldImage->delete();
                $return['status'] = true;
                $return['version'] = $this->API_VERSION;
            } else {
                $return['error'] = 'Could not delete empty image';
            }
        } else {
            $return['error'] = 'Could not find with image id = ' . $imageId;
        }

        header('Content-Type: application/json');
        die(json_encode($return));
    }

    /**
     * @api {get} index.php?action=getcategories&fc=module&module=apimodule&controller=products  getCategoriesList
     * @apiName getCategoriesList
     * @apiGroup All
     *
     * @apiParam {Token} token your unique token.
     * @apiParam {Number} category_id unique category ID.
     *
     * @apiSuccess {Array[]}  response                           Array with content response.
     * @apiSuccess {Number}   version                            Current API version.
     * @apiSuccess {Bool}     status                             Response status.
     *
     * @apiSuccess {Array[]}  response.categories                Array of categories.
     * @apiSuccess {string}   response.categories.name           Category name.
     * @apiSuccess {string}   response.categories.parent         Is there a parent category ?
     * @apiSuccess {string}   response.categories.category_id    Category id.
     *
     *
     * @apiSuccessExample Success-Response:
     *  HTTP/1.1 200 OK {
     *       "status": true,
     *       "response": {
     *       "images": [
     *       {
     *       "image_id": -1,
     *       "image": ""
     *       },
     *       {
     *       "image": "http://prestashop1721.pixy.pro/36-home_default/erttre.jpg",
     *       "image_id": "36"
     *       },
     *       {
     *       "image": "http://prestashop1721.pixy.pro/37-home_default/erttre.jpg",
     *       "image_id": "37"
     *       },
     *       {
     *       "image": "http://prestashop1721.pixy.pro/38-home_default/erttre.jpg",
     *       "image_id": "38"
     *       },
     *       {
     *       "image": "http://prestashop1721.pixy.pro/39-home_default/erttre.jpg",
     *       "image_id": "39"
     *       },
     *       {
     *       "image": "http://prestashop1721.pixy.pro/40-home_default/erttre.jpg",
     *       "image_id": "40"
     *       },
     *       {
     *       "image": "http://prestashop1721.pixy.pro/41-home_default/erttre.jpg",
     *       "image_id": "41"
     *       },
     *       {
     *       "image": "http://prestashop1721.pixy.pro/42-home_default/erttre.jpg",
     *       "image_id": "42"
     *       }
     *       ],
     * "product_id": "9",
     * "vendor_code": "demo_3",
     * "status_name": "Enabled",
     * "categories": [],
     * "options": [],
     * "description": "\u2028",
     * "quantity": "3333",
     * "price": "255.00",
     * "name": "Printed%20Dress",
     * "currency_code": "UAH"
     * },
     * "version": 2
     * }
     * @apiErrorExample Error-Response:
     * {
     *      "Error" : "Not one category not found",
     *      "version": 1.0,
     *      "Status" : false
     * }
     *
     *
     */

    public function getCategoriesList()
    {
        $return = [];
        $return['status'] = false;
                $id = $this->strParam('category_id') === '-1' ? -1 : $this->intParam('category_id');
        if ($id == -1) {
            $results = $this->getAllCategories();
        } else {
            $results = $this->getChildCategories($id);
        }

        if (count($results)) {
            $output = [];
            foreach ($results as $result) {
                if ($result['id_category'] == 1 || $result['id_category'] == 2) {
                    continue;
                }
                $tmp = [];
                $tmp['category_id'] = $result['id_category'];
                $tmp['name'] = $result['name'];
//                if ($id == -1)
                $tmp['parent'] = false;
                $output[$tmp['category_id']] = $tmp;
                if (!empty($result['child_count']) && $result['child_count']) {
                    $output[$tmp['category_id']]['parent'] = true;
                }
//                if ($id == -1) {
//                    if ($result['id_parent']) {
//                        if ($result['id_parent'] != 1 && $result['id_parent'] != 2) {
//                            $output[$result['id_parent']]['parent'] = true;
//                        }
//                    }
//                }
            }
            $return['status'] = true;
            $return['version'] = $this->API_VERSION;
            $return['response']['categories'] = array_values($output);
        } else {
            $return['error'] = 'No items found';
        }
        header('Content-Type: application/json');
        die(json_encode($return));
    }

    private function getAllCategories()
    {
        $id_lang = $this->context->language->id;
        $sql = "SELECT a.`id_category`, `name`, `description`, 
                sa.`position` AS `position`, `id_parent`, 
                `active` , sa.position position, 
                 (SELECT COUNT(*) as parent FROM `" . _DB_PREFIX_ . "category` categ 
                 WHERE categ.id_parent = a.id_category) AS child_count
                FROM `" . _DB_PREFIX_ . "category` a 
                LEFT JOIN `" . _DB_PREFIX_ . "category_lang` b 
                ON (b.`id_category` = a.`id_category` AND b.`id_lang` = " . $id_lang . " AND b.`id_shop` = 1) 
                LEFT JOIN `" . _DB_PREFIX_ . "category_shop` sa 
                ON (a.`id_category` = sa.`id_category` AND sa.id_shop = 1) 
                WHERE (a.id_parent = 1 OR a.id_parent = 2)
                ORDER BY sa.`position`";

        $results = Db::getInstance()->ExecuteS($sql);
        return $results;
    }

        private function getChildCategories($category)
    {
        $category = (int)$category;
        $id_lang = $this->context->language->id;

        $sql = "SELECT a.`id_category`, `name`, `description`, 
                sa.`position` AS `position`, `id_parent`, 
                `active` , sa.position position, 
                (SELECT COUNT(*) as parent FROM `" . _DB_PREFIX_ . "category` categ
                 WHERE categ.id_parent = a.id_category) AS child_count
                FROM `" . _DB_PREFIX_ . "category` a 
                LEFT JOIN `" . _DB_PREFIX_ . "category_lang` b 
                ON (b.`id_category` = a.`id_category` AND b.`id_lang` = " . $id_lang . " AND b.`id_shop` = 1) 
                LEFT JOIN `" . _DB_PREFIX_ . "category_shop` sa 
                ON (a.`id_category` = sa.`id_category` AND sa.id_shop = 1) 
                WHERE a.`id_parent` = $category 
                ORDER BY sa.`position`";
        $results = Db::getInstance()->ExecuteS($sql);
        return $results;
    }

    /**
     * copyImg copy an image located in $url and save it in a path
     * according to $entity->$id_entity .
     * $id_image is used if we need to add a watermark
     *
     * @param int $id_entity id of product or category (set in entity)
     * @param int $id_image (default null) id of the image if watermark enabled.
     * @param string $url path or url to use
     * @param string $entity 'products' or 'categories'
     * @param bool $regenerate
     * @return bool
     */
    protected static function copyImg($id_entity, $id_image = null, $url = '', $entity = 'products', $regenerate = true)
    {
        $tmpfile = tempnam(_PS_TMP_IMG_DIR_, 'ps_import');
        $watermark_types = explode(',', Configuration::get('WATERMARK_TYPES'));

        switch ($entity) {
            default:
            case 'products':
                $image_obj = new Image($id_image);
                $path = $image_obj->getPathForCreation();
                break;
            case 'categories':
                $path = _PS_CAT_IMG_DIR_ . (int)$id_entity;
                break;
            case 'manufacturers':
                $path = _PS_MANU_IMG_DIR_ . (int)$id_entity;
                break;
            case 'suppliers':
                $path = _PS_SUPP_IMG_DIR_ . (int)$id_entity;
                break;
        }

        $url = urldecode(trim($url));
        $parced_url = parse_url($url);

        if (!empty($parced_url['path'])) {
            $uri = ltrim($parced_url['path'], '/');
            $parts = explode('/', $uri);
            foreach ($parts as &$part) {
                $part = rawurlencode($part);
            }
            unset($part);
            $parced_url['path'] = '/' . implode('/', $parts);
        }

        if (!empty($parced_url['query'])) {
            $query_parts = array();
            parse_str($parced_url['query'], $query_parts);
            $parced_url['query'] = http_build_query($query_parts);
        }

        // if (!function_exists('http_build_url')) {

        $http_build_url = new ApimoduleHttpBuildUrlModuleFrontController();

        //  }

        $url = $http_build_url->httpBuildUrl('', $parced_url);

        $orig_tmpfile = $tmpfile;

        if (Tools::copy($url, $tmpfile)) {
            // Evaluate the memory required to resize the image: if it's too much, you can't resize it.
            if (!ImageManager::checkImageMemoryLimit($tmpfile)) {
                @unlink($tmpfile);
                return false;
            }

                        $tgt_width = $tgt_height = 0;
            $src_width = $src_height = 0;
            $error = 0;
            if (!ImageManager::resize(
                $tmpfile,
                $path . '.jpg',
                null,
                null,
                'jpg',
                false,
                $error,
                $tgt_width,
                $tgt_height,
                                5,
                $src_width,
                $src_height
            )) {
                @unlink($orig_tmpfile);
                return false;
            }

            $images_types = ImageType::getImagesTypes($entity, true);

            if ($regenerate) {
                //  $previous_path = null;
                $path_infos = array();
                $path_infos[] = array($tgt_width, $tgt_height, $path . '.jpg');
                foreach ($images_types as $image_type) {
                    $tmpfile = self::getBestPath($image_type['width'], $image_type['height'], $path_infos);

                    if (ImageManager::resize(
                        $tmpfile,
                        $path . '-' . stripslashes($image_type['name']) . '.jpg',
                        $image_type['width'],
                        $image_type['height'],
                        'jpg',
                        false,
                        $error,
                        $tgt_width,
                        $tgt_height,
                        5,
                        $src_width,
                        $src_height
                    )
                    ) {
                        // the last image should not be added in the candidate list if it's
                        // bigger than the original image
                        if ($tgt_width <= $src_width && $tgt_height <= $src_height) {
                            $path_infos[] = array($tgt_width, $tgt_height, $path . '-' .
                                stripslashes($image_type['name']) . '.jpg');
                        }
                        if ($entity == 'products') {
                            if (is_file(_PS_TMP_IMG_DIR_ . 'product_mini_' . (int)$id_entity . '.jpg')) {
                                unlink(_PS_TMP_IMG_DIR_ . 'product_mini_' . (int)$id_entity . '.jpg');
                            }
                            if (is_file(_PS_TMP_IMG_DIR_ . 'product_mini_' . (int)$id_entity . '_' .
                                (int)Context::getContext()->shop->id . '.jpg')) {
                                unlink(_PS_TMP_IMG_DIR_ . 'product_mini_' . (int)$id_entity . '_' .
                                    (int)Context::getContext()->shop->id . '.jpg');
                            }
                        }
                    }
                    if (in_array($image_type['id_image_type'], $watermark_types)) {
                        Hook::exec('actionWatermark', array('id_image' => $id_image, 'id_product' => $id_entity));
                    }
                }
            }
        } else {
            @unlink($orig_tmpfile);
            return false;
        }
        unlink($orig_tmpfile);
        return true;
    }

    /**
     * copyImg copy an image located in $url and save it in a path
     * according to $entity->$id_entity .
     * $id_image is used if we need to add a watermark
     *
     * @param int $id_entity id of product or category (set in entity)
     * @param int $id_image (default null) id of the image if watermark enabled.
     * @param string $url path or url to use
     * @param string entity 'products' or 'categories'
     * @return void
     */
    protected static function copyImgOld($id_entity, $id_image = null, $url = '', $entity = 'products')
    {
        $tmpfile = tempnam(_PS_TMP_IMG_DIR_, 'ps_import');
        $watermark_types = explode(',', Configuration::get('WATERMARK_TYPES'));

        switch ($entity) {
            default:
            case 'products':
                $image_obj = new Image($id_image);
                $path = $image_obj->getPathForCreation();
                break;
            case 'categories':
                $path = _PS_CAT_IMG_DIR_ . (int)$id_entity;
                break;
        }
        $url = str_replace(' ', '%20', trim($url));

        // Evaluate the memory required to resize the image: if it's too much, you can't resize it.
        if (!ImageManager::checkImageMemoryLimit($url)) {
            return false;
        }


        // 'file_exists' doesn't work on distant file, and getimagesize make the import slower.
        // Just hide the warning, the traitment will be the same.
        if (@copy($url, $tmpfile)) {
                        if (!ImageManager::resize($tmpfile, $path . '.jpg')) {
                @unlink($tmpfile);
                return false;
            }
            $images_types = ImageType::getImagesTypes($entity);
            foreach ($images_types as $image_type) {
                ImageManager::resize(
                    $tmpfile,
                    $path . '-' . stripslashes($image_type['name']) . '.jpg',
                    $image_type['width'],
                    $image_type['height']
                );
            }
            if (in_array($image_type['id_image_type'], $watermark_types)) {
                Hook::exec('actionWatermark', array('id_image' => $id_image, 'id_product' => $id_entity));
            }
        } else {
            unlink($tmpfile);
            return false;
        }
        unlink($tmpfile);
        return true;
    }

    /**
     * Ensure image links returned by different PrestaShop versions are absolute
     * without adding a second protocol prefix.
     *
     * @param string $url
     * @return string
     */
    private function normalizeImageUrl($url)
    {
        $url = trim((string)$url);
        if ($url === '') {
            return '';
        }

        if (preg_match('#^https?://#i', $url)) {
            return $url;
        }

        if (strpos($url, '//') === 0) {
            return (Configuration::get('PS_SSL_ENABLED') ? 'https:' : 'http:') . $url;
        }

        $protocol = Configuration::get('PS_SSL_ENABLED') ? 'https://' : 'http://';
        return $protocol . ltrim($url, '/');
    }

    private static function getBestPath($tgt_width, $tgt_height, $path_infos)
    {
        $path_infos = array_reverse($path_infos);
        $path = '';
        foreach ($path_infos as $path_info) {
            list($width, $height, $path) = $path_info;
            if ($width >= $tgt_width && $height >= $tgt_height) {
                return $path;
            }
        }
        return $path;
    }
}
