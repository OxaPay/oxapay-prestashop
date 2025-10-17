<?php
/**
 * PrestaPay - A Sample Payment Module for PrestaShop 1.7
 *
 * Order Validation Controller
 *
 * @author Andresa Martins <contact@andresa.dev>
 * @copyright Since 2007 PrestaShop SA and Contributors
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License version 3.0
 */
class OxaPayCallbackModuleFrontController extends ModuleFrontController
{

    public $ssl = true;

    public function postProcess()
    {
        $postData = file_get_contents('php://input');
        $data = json_decode($postData, true);
        $apiSecretKey = Configuration::getGlobalValue('OXAPAY_MERCHANT_KEY');
        $hmacHeader = $_SERVER['HTTP_HMAC'];
        $calculatedHmac = hash_hmac('sha512', $postData, $apiSecretKey);
        
        if ($calculatedHmac === $hmacHeader) {
            $cart_id = (int)Tools::getValue('cartId');
            $order_id = Order::getOrderByCartId($cart_id);
            $order = new Order($order_id);
            switch ($data['status']) {
            case 'Paid':
                $order_status = 'PS_OS_PAYMENT';
                break;
            case 'Waiting':
                $order_status = 'OXAPAY_PENDING';
                break;
            case 'Paying':
                $order_status = 'OXAPAY_CONFIRMING';
                break;
            case 'Expired':
                $order_status = 'OXAPAY_EXPIRED';
                break;
            case 'Failed':
                $order_status = 'PS_OS_CANCELED';
                break;
            default:
                $order_status = false;
            }
            $history = new OrderHistory();
            $history->id_order = $order->id;
            $history->changeIdOrderState((int)Configuration::get($order_status), $order->id);
            $history->addWithemail(true, array(
                'order_name' => Tools::getValue('cartId'),
            ));
    
            $this->context->smarty->assign(array(
                'text' => 'OK'
            ));
            http_response_code(200);
            echo 'OK';
            exit;
        }
            else {
            http_response_code(400);
            echo 'Invalid HMAC signature';
        }


    }
}