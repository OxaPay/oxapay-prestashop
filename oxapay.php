<?php
/**
 *  @author    oxapay
 *  @copyright oxapay.com
 *  @license   https://opensource.org/licenses/AFL-3.0 Academic Free License version 3.0
 *
 *  @version   1.0
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

use PrestaShop\PrestaShop\Core\Payment\PaymentOption;

class OxaPay extends PaymentModule
{
    private $_html = '';
    private $_postErrors = [];

    public $address;

    private $payment;

    public function __construct()
    {
        $this->name = 'oxapay';
        $this->tab = 'payments_gateways';
        $this->version = '1.0.0';
        $this->author = 'OxaPay.com';
        $this->need_instance = 0;
        $this->ps_versions_compliancy = array('min' => '1.6', 'max' => _PS_VERSION_);
        $this->controllers = ['validation','callback'];

        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->l('OxaPay');
        $this->description = $this->l('OxaPay is a leading crypto payment gateway that enables businesses to accept payments in various cryptocurrencies securely.');

        $this->confirmUninstall = $this->l('Are you sure you want to uninstall?');

        if (!Configuration::get('oxapay')) {
            $this->warning = $this->l('No name provided');
        }

        return $this->warning;
    }

    public function install()
    {
        $order_pending = new OrderState();
        $order_pending->name = [];
        foreach (Language::getLanguages() as $language) {
            $order_pending->name[$language['id_lang']] = 'Awaiting OxaPay Payment';
        }
        $order_pending->send_email = false;
        $order_pending->color = '#4169E1';
        $order_pending->hidden = false;
        $order_pending->delivery = false;
        $order_pending->logable = false;
        $order_pending->invoice = false;
        $order_pending->module_name = $this->name;
        $order_pending->template = 'OXAPAY_PENDING';
        $order_pending->add();

        $order_expired = new OrderState();
        $order_expired->name = [];
        foreach (Language::getLanguages() as $language) {
            $order_expired->name[$language['id_lang']] = 'OxaPay payment Expired';
        }
        $order_expired->send_email = false;
        $order_expired->color = '#DC143C';
        $order_expired->hidden = false;
        $order_expired->delivery = false;
        $order_expired->logable = false;
        $order_expired->invoice = false;
        $order_expired->module_name = $this->name;
        $order_expired->template = 'OXAPAY_EXPIRED';
        $order_expired->add();

        
        $order_confirming = new OrderState();
        $order_confirming->name = [];
        foreach (Language::getLanguages() as $language) {
            $order_confirming->name[$language['id_lang']] = 'Awaiting OxaPay Payment Confirmations';
        }
        $order_confirming->send_email = false;
        $order_confirming->color = '#d9ff94';
        $order_confirming->hidden = false;
        $order_confirming->delivery = false;
        $order_confirming->logable = false;
        $order_confirming->invoice = false;
        $order_confirming->module_name = $this->name;
        $order_confirming->template = 'OXAPAY_CONFIRMING';
        $order_confirming->add();


        $order_new = new OrderState();
        $order_new->name = [];
        foreach (Language::getLanguages() as $language) {
            $order_new->name[$language['id_lang']] = 'New OxaPay Invoice';
        }
        $order_new->send_email = false;
        $order_new->color = '#25d10a';
        $order_new->hidden = false;
        $order_new->delivery = false;
        $order_new->logable = false;
        $order_new->invoice = false;
        $order_new->module_name = $this->name;
        $order_new->template = 'OXAPAY_NEW';
        $order_new->add();

        Configuration::updateValue('OXAPAY_PENDING', $order_pending->id);
        Configuration::updateValue('OXAPAY_EXPIRED', $order_expired->id);
        Configuration::updateValue('OXAPAY_CONFIRMING', $order_confirming->id);
        Configuration::updateValue('OXAPAY_NEW', $order_new->id);

        if (!parent::install()
            || !$this->registerHook('paymentReturn')
            || !$this->registerHook('paymentOptions')) {
            return false;
        }
        return true;

    }

    public function uninstall()
    {        
        $order_state_new = new OrderState(Configuration::get('OXAPAY_NEW'));
        $order_state_pending = new OrderState(Configuration::get('OXAPAY_PENDING'));
        $order_state_expired = new OrderState(Configuration::get('OXAPAY_EXPIRED'));
        $order_state_confirming = new OrderState(Configuration::get('OXAPAY_CONFIRMING'));

        return (
            Configuration::deleteByName('oxapay') &&
            $order_state_pending->delete() &&
            $order_state_expired->delete() &&
            $order_state_new->delete() &&
            $order_state_confirming->delete() &&
            parent::uninstall()
        );

    }
    private function postValidation()
    {
        if (Tools::isSubmit('btnSubmit')) {
            if (!Tools::getValue('OXAPAY_MERCHANT_KEY')) {
                $this->_postErrors[] = $this->trans('The "Merchant API Key" is required.', [], 'Modules.Checkpayment.Admin');
            }
        }
    }

    private function postProcess()
    {
        if (Tools::isSubmit('btnSubmit')) {
            Configuration::updateValue('OXAPAY_MERCHANT_KEY', Tools::getValue('OXAPAY_MERCHANT_KEY'));
            Configuration::updateValue('OXAPAY_SANDBOX_MODE', Tools::getValue('OXAPAY_SANDBOX_MODE'));
            Configuration::updateValue('OXAPAY_TEXT_BUTTON_PAY', Tools::getValue('OXAPAY_TEXT_BUTTON_PAY'));
        }
        $this->_html .= $this->displayConfirmation($this->trans('Settings updated', [], 'Admin.Notifications.Success'));
    }
    public function getContent()
    {
        $this->_html = '';

        if (Tools::isSubmit('btnSubmit')) {
            $this->postValidation();
            if (!count($this->_postErrors)) {
                $this->postprocess();
            } else {
                foreach ($this->_postErrors as $err) {
                    $this->_html .= $this->displayError($err);
                }
            }
        }

        $this->_html .= $this->_displayCheck();
        $this->_html .= $this->renderForm();

        return $this->_html;
    }


    public function hookOrderConfirmation($params)
    {
    }

    public function hookPaymentReturn($params)
    {
        if (!$this->active) {
            return;
        }

        $order = $params['order'];
        $url = 'https://api.oxapay.com/v1/payment/invoice';
        
        $data = array(
            'amount' => $order->total_paid,
            'currency' => (new Currency($order->id_currency))->iso_code,
            'callback_url' => $this->context->link->getModuleLink('oxapay', 'callback', array('cartId' => $order->id_cart)),
            'order_id' => 'prestashop_id_' . $order->id_cart . '_code_' . $order->reference,
            'return_url' => $this->context->link->getPageLink('order-confirmation.php'),
            'lifetime' => '75',
            'sandbox' => Configuration::getGlobalValue('OXAPAY_SANDBOX_MODE')
        );
        
        $headers = [
            'Content-Type: application/json',
            'origin: oxa-presta-shop-plugin-v-1.0.0',
            'merchant_api_key: ' . Configuration::getGlobalValue('OXAPAY_MERCHANT_KEY')
        ];
        
        $options = array(
            'http' => array(
                'header'  => implode("\r\n", $headers),
                'method'  => 'POST',
                'content' => json_encode($data),
            ),
        );
        $context  = stream_context_create($options);
        $response = file_get_contents($url, false, $context);
        $result = json_decode($response);
        $textButton = !empty(Configuration::getGlobalValue('OXAPAY_TEXT_BUTTON_PAY')) ? Configuration::getGlobalValue('OXAPAY_TEXT_BUTTON_PAY') : 'Pay with OxaPay';

        $this->smarty->assign(['textButton' => $textButton]);
        $this->smarty->assign(['url' => $result->data->payment_url]);

        return $this->fetch('module:oxapay/views/templates/hook/payment_return.tpl');
    }


    public function hookPaymentOptions($params)
    {
        if (!$this->active) {
            return;
        }
        $formAction = $this->context->link->getModuleLink($this->name, 'validation', [], true);
        $this->smarty->assign(['action' => $formAction]);
        $paymentForm = $this->fetch('module:oxapay/views/templates/hook/payment_options.tpl');
        $newOption = new PrestaShop\PrestaShop\Core\Payment\PaymentOption();
        $newOption->setModuleName($this->displayName)
            ->setCallToActionText($this->displayName)
            ->setAction($formAction)
            ->setForm($paymentForm);

        $payment_options = [$newOption];

        return $payment_options;
    }

    private function _displayCheck()
    {
        return $this->display(__FILE__, './views/templates/hook/infos.tpl');
    }

    public function renderForm()
    {
        $fields_form = [
            'form' => [
                'legend' => [
                    'title' => $this->trans('Contact details', [], 'Modules.Checkpayment.Admin'),
                    'icon' => 'icon-envelope',
                ],
                'input' => [
                    [
                        'type' => 'text',
                        'label' => 'Merchant API Key',
                        'name' => 'OXAPAY_MERCHANT_KEY',
                        'required' => true,
                    ],
                    [
                        'type' => 'text',
                        'label' => 'Pay Now Button Text: ',
                        'name' => 'OXAPAY_TEXT_BUTTON_PAY',
                        'required' => false,
                    ],
                    [
                        'type' => 'switch',
                        'label' => 'Sandbox Mode:',
                        'name' => 'OXAPAY_SANDBOX_MODE',
                        'is_bool' => true,
                        'values' => [
                            [
                                'id' => 'sandbox_on',
                                'value' => 1,
                                'label' => $this->trans('Enabled', [], 'Admin.Global'),
                            ],
                            [
                                'id' => 'sandbox_off',
                                'value' => 0,
                                'label' => $this->trans('Disabled', [], 'Admin.Global'),
                            ],
                        ],
                    ],
                ],
                'submit' => [
                    'title' => $this->trans('Save', [], 'Admin.Actions'),
                ],
            ],
        ];

        $helper = new HelperForm();
        $helper->show_toolbar = false;
        $helper->id = (int) Tools::getValue('id_carrier');
        $helper->identifier = $this->identifier;
        $helper->submit_action = 'btnSubmit';
        $helper->currentIndex = $this->context->link->getAdminLink('AdminModules', false) . '&configure=' . $this->name . '&tab_module=' . $this->tab . '&module_name=' . $this->name;
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->tpl_vars = [
            'fields_value' => $this->getConfigFieldsValues(),
        ];

        return $helper->generateForm([$fields_form]);
    }

    public function getConfigFieldsValues()
    {
        return [
            'OXAPAY_MERCHANT_KEY' => Tools::getValue('OXAPAY_MERCHANT_KEY', Configuration::get('OXAPAY_MERCHANT_KEY')),
            'OXAPAY_SANDBOX_MODE' => Tools::getValue('OXAPAY_SANDBOX_MODE', Configuration::get('OXAPAY_SANDBOX_MODE')),
            'OXAPAY_TEXT_BUTTON_PAY' => Tools::getValue('OXAPAY_TEXT_BUTTON_PAY', Configuration::get('OXAPAY_TEXT_BUTTON_PAY')),
        ];
    }

}
