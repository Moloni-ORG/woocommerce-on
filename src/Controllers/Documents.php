<?php
// phpcs:ignoreFile WordPress.Security.EscapeOutput.ExceptionNotEscaped

namespace MoloniOn\Controllers;

use MoloniOn\API\Documents\BillsOfLading;
use MoloniOn\API\Documents\Estimate;
use MoloniOn\API\Documents\Invoice;
use MoloniOn\API\Documents\InvoiceReceipt;
use MoloniOn\API\Documents\ProFormaInvoice;
use MoloniOn\API\Documents\PurchaseOrder;
use MoloniOn\API\Documents\Receipt;
use MoloniOn\API\Documents\SimplifiedInvoice;
use MoloniOn\Curl;
use MoloniOn\Enums\Boolean;
use MoloniOn\Enums\Countries;
use MoloniOn\Enums\DocumentStatus;
use MoloniOn\Enums\DocumentTypes;
use MoloniOn\Exceptions\APIExeption;
use MoloniOn\Exceptions\DocumentError;
use MoloniOn\Exceptions\DocumentWarning;
use MoloniOn\Services\Documents\CreateDocumentPDF;
use MoloniOn\Services\Documents\SendDocumentMail;
use MoloniOn\Context;
use MoloniOn\Tools;
use WC_Order;
use WC_Order_Item_Fee;
use WC_Order_Item_Product;

/**
 * Class Documents
 * Used to create and/or update a Moloni Document
 */
class Documents
{
    /**
     * Field used in filter to cancel document creation
     *
     * @var bool
     */
    public $stopProcess = false;

    /** @var array */
    private $company;

    /** @var array */
    private $fiscalZone;

    /**
     * Related documents
     *
     * @var array
     */
    private $relatedDocuments = [];

    /** @var WC_Order */
    private $order;

    /**
     * @var array
     */
    private $document = [];

    /** @var int */
    private $documentId = 0;

    /**
     * Moloni document total
     *
     * @var float
     */
    private $documentTotal = 0.0;

    /**
     * Moloni document exchage total total
     *
     * @var float
     */
    private $documentExchageTotal = 0.0;


    /** @var int */
    private $customerId = 0;

    /** @var int */
    private $documentSetId;

    /** @var string */
    private $ourReference = '';

    /** @var string */
    private $yourReference = '';

    /** @var string in Y-m-d */
    private $date;

    /** @var string in Y-m-d */
    private $expirationDate;

    // Delivery parameters being used if the option is set
    private $deliveryLoadDate;
    private $deliveryMethodId = 0;

    private $deliveryLoadAddress = '';
    private $deliveryLoadCity = '';
    private $deliveryLoadZipCode = '';
    private $deliveryLoadCountryId = '';

    private $deliveryUnloadAddress = '';
    private $deliveryUnloadCity = '';
    private $deliveryUnloadZipCode = '';
    private $deliveryUnloadCountryId = '';
    private $notes = '';

    private $products = [];
    private $payments = [];

    /** @var int[] Indexes of $products that are services (never transported) */
    private $serviceLines = [];

    /** @var float Order value of the goods lines (what a bill of lading without services is worth) */
    private $goodsTotal = 0.0;

    private $documentType = '';
    private $documentTypeName = '';
    private $documentStatus = 0;

    private $useShipping = 0;
    private $sendEmail = 0;

    private $currencyExchangeId = 0;
    private $currencyExchangeExchange = 0;

    /**
     * Documents constructor.
     *
     * @param WC_Order $order
     * @param array $company
     *
     * @throws DocumentError
     */
    public function __construct(WC_Order $order, array $company)
    {
        $this->order = $order;
        $this->company = $company;

        $this->init();
    }

    /**
     * Resets some values after cloning
     *
     * @return void
     */
    public function __clone()
    {
        $this->document = [];
        $this->documentId = 0;
        $this->documentTotal = 0;
        $this->documentExchageTotal = 0;

        /** The currency exchange is kept: the cloned lines already have their prices converted with it */

        $this->relatedDocuments = [];
    }

    /**
     * Relate a document wiht the current one
     *
     * @param int $documentId Document id to associate
     * @param float $value Total value to associate
     * @param array $products Document products
     *
     * @return $this
     */
    public function addRelatedDocument(int $documentId, float $value, array $products = []): Documents
    {
        $this->relatedDocuments[] = [
            'documentId' => $documentId,
            'value' => $value,
            'products' => $products
        ];

        return $this;
    }

    /**
     * Creates an document
     *
     * @return $this
     *
     * @throws DocumentWarning
     * @throws DocumentError
     */
    public function createDocument(): Documents
    {
        apply_filters('moloni_on_before_insert_document', $this);

        if ($this->stopProcess) {
            throw new DocumentError(__('Document creation stopped', 'moloni-on'));
        }

        if ($this->documentType === DocumentTypes::BILLS_OF_LADING && empty($this->getGoodsLines())) {
            throw new DocumentError(__('The order has no goods to transport, only services.', 'moloni-on'));
        }

        $keyString = '';
        $mutation = [];
        $props = $this->mapPropsToValues();

        try {
            switch ($this->documentType) {
                case DocumentTypes::INVOICE:
                    $mutation = Invoice::mutationInvoiceCreate($props);
                    $keyString = 'invoiceCreate';
                    break;
                case DocumentTypes::INVOICE_RECEIPT:
                    $mutation = InvoiceReceipt::mutationInvoiceReceiptCreate($props);
                    $keyString = 'invoiceReceiptCreate';
                    break;
                case DocumentTypes::RECEIPT:
                    $mutation = Receipt::mutationReceiptCreate($props);
                    $keyString = 'receiptCreate';
                    break;
                case DocumentTypes::ESTIMATE:
                    $mutation = Estimate::mutationEstimateCreate($props);
                    $keyString = 'estimateCreate';
                    break;
                case DocumentTypes::PURCHASE_ORDER:
                    $mutation = PurchaseOrder::mutationPurchaseOrderCreate($props);
                    $keyString = 'purchaseOrderCreate';
                    break;
                case DocumentTypes::PRO_FORMA_INVOICE:
                    $mutation = ProFormaInvoice::mutationProFormaInvoiceCreate($props);
                    $keyString = 'proFormaInvoiceCreate';
                    break;
                case DocumentTypes::SIMPLIFIED_INVOICE:
                    $mutation = SimplifiedInvoice::mutationSimplifiedInvoiceCreate($props);
                    $keyString = 'simplifiedInvoiceCreate';
                    break;
                case DocumentTypes::BILLS_OF_LADING:
                    $mutation = BillsOfLading::mutationBillsOfLadingCreate($props);
                    $keyString = 'billsOfLadingCreate';
                    break;
                default:
                    throw new DocumentError(
                        // Translators: %1$s is the document type.
                        sprintf(__('Unknown document type: %1$s', 'moloni-on'), $this->documentType),
                        ['document_type' => $this->documentType]
                    );
            }
        } catch (APIExeption $e) {
            throw new DocumentError(
                __('Error creating document', 'moloni-on'),
                [
                    'message' => $e->getMessage(),
                    'data' => $e->getData(),
                ]
            );
        }

        $this->document = $mutation['data'][$keyString]['data'] ?? [];

        if (!isset($this->document['documentId'])) {
            throw new DocumentError(
                __('Error creating document', 'moloni-on'),
                Curl::getLog()
            );
        }

        $this->documentId = (int)$this->document['documentId'];
        $this->documentTotal = (float)$this->document['totalValue'];
        $this->documentExchageTotal = $this->document['currencyExchangeTotalValue'] > 0 ?
            (float)$this->document['currencyExchangeTotalValue'] :
            $this->documentTotal;

        $this->saveRecord();

        apply_filters('moloni_on_after_insert_document', $this);

        if ($this->shouldCloseDocument()) {
            $this->closeDocument();
        } else {
            $note = __('Document inserted as a draft in Moloni ON', 'moloni-on');
            $note .= " (" . $this->documentTypeName . ")";

            $this->order->add_order_note($note);
        }

        $this->saveLog();

        return $this;
    }

    /**
     * Close a document based on its id
     *
     * @throws DocumentWarning
     * @throws DocumentError
     */
    public function closeDocument()
    {
        $orderTotal = ((float)$this->order->get_total() - (float)$this->order->get_total_refunded());
        $documentTotal = $this->getDocumentExchageTotal();

        /** Services were left out of the bill of lading, so it can only match the goods value */
        if ($this->documentType === DocumentTypes::BILLS_OF_LADING && !empty($this->serviceLines)) {
            $orderTotal = $this->goodsTotal;
        }

        if (abs($orderTotal - $documentTotal) > 0.01) {
            $note = __('Document inserted as a draft in Moloni ON', 'moloni-on');
            $note .= " (" . $this->documentTypeName . ")";

            $this->order->add_order_note($note);

            $viewUrl = Context::getAdminUrl("action=getInvoice&id={$this->documentId}");

            throw new DocumentWarning(
                __('The document has been inserted but the totals do not match. ', 'moloni-on') .
                '<a href="' . esc_url($viewUrl) . '" target="_BLANK">' . __('See document', 'moloni-on') . '</a>'
            );
        }

        $keyString = '';
        $mutation = [];

        $variables = [
            'data' => [
                'documentId' => $this->documentId,
                'status' => DocumentStatus::CLOSED
            ]
        ];

        /** The API validates the transport fields against the update payload, not the stored draft */
        if ($this->documentType === DocumentTypes::BILLS_OF_LADING) {
            $variables['data'] += $this->getDeliveryValues();
        }

        try {
            switch ($this->documentType) {
                case DocumentTypes::INVOICE:
                    $mutation = Invoice::mutationInvoiceUpdate($variables);

                    $keyString = 'invoiceUpdate';
                    break;
                case DocumentTypes::INVOICE_RECEIPT:
                    $mutation = InvoiceReceipt::mutationInvoiceReceiptUpdate($variables);

                    $keyString = 'invoiceReceiptUpdate';
                    break;
                case DocumentTypes::RECEIPT:
                    $mutation = Receipt::mutationReceiptUpdate($variables);
                    $keyString = 'receiptUpdate';
                    break;
                case DocumentTypes::ESTIMATE:
                    $mutation = Estimate::mutationEstimateUpdate($variables);
                    $keyString = 'estimateUpdate';
                    break;
                case DocumentTypes::PURCHASE_ORDER:
                    $mutation = PurchaseOrder::mutationPurchaseOrderUpdate($variables);
                    $keyString = 'purchaseOrderUpdate';
                    break;
                case DocumentTypes::PRO_FORMA_INVOICE:
                    $mutation = ProFormaInvoice::mutationProFormaInvoiceUpdate($variables);
                    $keyString = 'proFormaInvoiceUpdate';
                    break;
                case DocumentTypes::SIMPLIFIED_INVOICE:
                    $mutation = SimplifiedInvoice::mutationSimplifiedInvoiceUpdate($variables);
                    $keyString = 'simplifiedInvoiceUpdate';
                    break;
                case DocumentTypes::BILLS_OF_LADING:
                    $mutation = BillsOfLading::mutationBillsOfLadingUpdate($variables);
                    $keyString = 'billsOfLadingUpdate';
                    break;
            }
        } catch (APIExeption $e) {
            throw new DocumentError(
                __('Error closing document', 'moloni-on'),
                [
                    'message' => $e->getMessage(),
                    'data' => $e->getData(),
                ]
            );
        }

        if (isset($mutation['errors']) || !isset($mutation['data'][$keyString]['data'])) {
            throw new DocumentError(
                __('Error closing document', 'moloni-on'),
                [
                    'variables' => $variables,
                    'mutation' => $mutation,
                ]
            );
        }

        // Send email to the client
        if ($this->shouldSendEmail()) {
            new CreateDocumentPDF(
                $this->documentId,
                $this->documentType
            );
            new SendDocumentMail(
                $this->documentId,
                $this->documentType,
                $this->order->get_billing_first_name() . ' ' . $this->order->get_billing_last_name(),
                $this->order->get_billing_email()
            );

            $this->order->add_order_note(__('Document sent by email to the customer', 'moloni-on'));
        }

        apply_filters('moloni_on_after_close_document', $this);

        $note = __('Document inserted in Moloni ON', 'moloni-on');
        $note .= " (" . $this->documentTypeName . ")";

        $this->order->add_order_note($note);
    }

    //          PRIVATES          //

    /**
     * Initialize document values
     *
     * @return void
     *
     * @throws DocumentError
     */
    private function init(): void
    {
        apply_filters('moloni_on_before_start_document', $this);

        $this
            ->setYourReference()
            ->setOurReference()
            ->setDates()
            ->setDocumentStatus()
            ->setCustomer()
            ->setDocumentSetId()
            ->setSendEmail()
            ->setFiscalZone()
            ->setProducts()
            ->setShipping()
            ->setFees()
            ->setExchangeRate()
            ->setShippingInformation()
            ->setDelivery()
            ->setPaymentMethod()
            ->setNotes();
    }

    /**
     * Save document log
     *
     * @return void
     */
    private function saveLog(): void
    {
        // Translators: %1$s is the document type name, %2$s is the order number.
        $message = sprintf(__('%1$s was created with success (%2$s)', 'moloni-on'),
            $this->documentTypeName,
            $this->order->get_order_number()
        );

        Context::logger()->info($message, [
            'tag' => 'service:create:document',
            'order_id' => $this->order->get_id(),
            'document_id' => $this->documentId,
            'document_status' => $this->documentStatus,
        ]);
    }

    /**
     * Save document id on order meta
     *
     * @return void
     */
    private function saveRecord(): void
    {
        $this->order->add_meta_data('_molonion_sent', $this->documentId);
        $this->order->save();
    }

    /**
     * Map this object properties to an array to insert/update a moloni document
     *
     * @return array
     */
    private function mapPropsToValues(): array
    {
        $variables = [
            'fiscalZone' => $this->company['fiscalZone']['fiscalZone'] ?? 'PT',
            'customerId' => $this->customerId,
            'documentSetId' => $this->documentSetId,
            'ourReference' => $this->ourReference,
            'yourReference' => $this->yourReference,
            'expirationDate' => $this->expirationDate,
            'date' => $this->date,
            'notes' => $this->notes,
            'status' => DocumentStatus::DRAFT,
        ];

        if (!empty($this->products) && $this->shouldAddProducts()) {
            $variables['products'] = $this->products;

            /** Services are not transported, keep only goods in bills of lading */
            if ($this->documentType === DocumentTypes::BILLS_OF_LADING) {
                $variables['products'] = $this->getGoodsLines();
            }
        }

        if (!empty($this->payments) && $this->shouldAddPayment()) {
            $variables['payments'] = $this->payments;
        }

        $variables += $this->getDeliveryValues();

        if (!empty($this->currencyExchangeId)) {
            $variables['currencyExchangeId'] = $this->currencyExchangeId;
            $variables['currencyExchangeExchange'] = $this->currencyExchangeExchange;
        }

        if (!empty($this->relatedDocuments)) {
            $relatedWithTotal = 0.0;
            $variables['relatedWith'] = [];

            foreach ($this->relatedDocuments as $related) {
                $relatedWithTotal += $related['value'];

                $variables['relatedWith'][] = [
                    'relatedDocumentId' => $related['documentId'],
                    'value' => $related['value'],
                ];

                /** Associate products from both documents */
                if (!empty($related['products']) && !empty($variables['products'])) {
                    /**
                     * The related document lines are an ordered subset of ours (e.g. a bill of lading without the services),
                     * so walk our lines forward until the ids match (beware if tring to do custom stuff)
                     */
                    $currentProductIndex = 0;
                    $productsCount = count($variables['products']);

                    foreach ($related['products'] as $associatedProduct) {
                        while ($currentProductIndex < $productsCount
                            && (int)$variables['products'][$currentProductIndex]['productId'] !== (int)$associatedProduct['productId']) {
                            $currentProductIndex++;
                        }

                        if ($currentProductIndex >= $productsCount) {
                            break;
                        }

                        $variables['products'][$currentProductIndex]['relatedDocumentId'] = (int)$related['documentId'];
                        $variables['products'][$currentProductIndex]['relatedDocumentProductId'] = (int)$associatedProduct['documentProductId'];
                        $currentProductIndex++;
                    }
                }
            }

            /** Just Receipts things */
            if ($this->documentType === DocumentTypes::RECEIPT) {
                unset(
                    $variables['expirationDate'],
                    $variables['ourReference'],
                    $variables['yourReference']
                );

                $variables['totalValue'] = $relatedWithTotal;
            }
        }

        return ['data' => $variables];
    }

    //          GETS          //

    /**
     * Get document id
     *
     * @return int
     */
    public function getDocumentId(): int
    {
        return $this->documentId ?? 0;
    }

    /**
     * Get document total
     *
     * @return float|int
     */
    public function getDocumentTotal()
    {
        return $this->documentTotal ?? 0;
    }

    /**
     * Get document exchange total
     *
     * @return float|int
     */
    public function getDocumentExchageTotal()
    {
        return $this->documentExchageTotal ?? 0;
    }

    /**
     * Get created document products
     *
     * @return array
     */
    public function getDocumentProducts(): array
    {
        return $this->document['products'] ?? [];
    }

    /**
     * Get document delivery values, if the document carries shipping information
     *
     * @return array
     */
    private function getDeliveryValues(): array
    {
        if (empty($this->deliveryMethodId) || !$this->shouldAddShippingInformation()) {
            return [];
        }

        return [
            'deliveryMethodId' => $this->deliveryMethodId,
            'deliveryLoadDate' => $this->deliveryLoadDate,
            'deliveryLoadAddress' => $this->deliveryLoadAddress,
            'deliveryLoadCity' => $this->deliveryLoadCity,
            'deliveryLoadZipCode' => $this->deliveryLoadZipCode,
            'deliveryLoadCountryId' => (int)$this->deliveryLoadCountryId,
            'deliveryUnloadAddress' => $this->deliveryUnloadAddress,
            'deliveryUnloadCity' => $this->deliveryUnloadCity,
            'deliveryUnloadZipCode' => $this->deliveryUnloadZipCode,
            'deliveryUnloadCountryId' => (int)$this->deliveryUnloadCountryId,
        ];
    }

    /**
     * Get the lines that are goods (not services)
     *
     * @return array
     */
    public function getGoodsLines(): array
    {
        return array_values(array_diff_key($this->products, array_flip($this->serviceLines)));
    }

    //          SETS          //

    /**
     * Set document reference
     *
     * @return $this
     */
    public function setYourReference(): Documents
    {
        $this->yourReference = '#' . $this->order->get_order_number();

        return $this;
    }

    /**
     * Set document reference
     *
     * @return $this
     */
    public function setOurReference(): Documents
    {
        $this->ourReference = '#' . $this->order->get_order_number();

        return $this;
    }

    /**
     * Set dates
     *
     * @return $this
     */
    public function setDates(): Documents
    {
        $this->date = gmdate('Y-m-d H:i:s');
        $this->expirationDate = gmdate('Y-m-d H:i:s');

        return $this;
    }

    /**
     * Set document status
     *
     * @param $documentStatus
     *
     * @return $this
     */
    public function setDocumentStatus($documentStatus = null): Documents
    {
        switch (true) {
            case $documentStatus !== null:
                $this->documentStatus = (int)$documentStatus;

                break;
            default:
                $this->documentStatus = Context::settings()->getInt('document_status', DocumentStatus::DRAFT);

                break;
        }

        return $this;
    }

    /**
     * Set costumer
     *
     * @return $this
     *
     * @throws DocumentError
     */
    public function setCustomer(): Documents
    {
        $this->customerId = (new OrderCustomer($this->order))->create();

        return $this;
    }

    /**
     * Set document type
     *
     * @param $documentType
     *
     * @return $this
     */
    public function setDocumentType($documentType = null): Documents
    {
        switch (true) {
            case !empty($documentType):
                $this->documentType = DocumentTypes::normalize($documentType);

                break;
            default:
                $this->documentType = Context::settings()->getString('document_type');

                break;
        }

        if (!empty($this->documentType)) {
            $this->documentTypeName = DocumentTypes::getDocumentTypeName($this->documentType);
        }

        return $this;
    }

    /**
     * Set fiscal zone used for line tax lookups (based on the WooCommerce
     * "tax based on" setting). The document itself is always sent with the
     * company's fiscal zone.
     *
     * @return $this
     *
     * @throws DocumentError
     */
    public function setFiscalZone(): Documents
    {
        $fiscalZone = [];
        $addressCode = '';
        $defaultValues = [
            'code' => $this->company['fiscalZone']['fiscalZone'] ?? 'PT',
            'countryId' => $this->company['country']['countryId'] ?? Countries::PORTUGAL
        ];

        switch (get_option('woocommerce_tax_based_on')) {
            case 'billing':
                $addressCode = $this->order->get_billing_country();

                break;
            case 'shipping':
                $addressCode = $this->order->get_shipping_country();

                break;
            case 'base':
            default:
                $fiscalZone = $defaultValues;

                break;
        }

        if (!empty($addressCode)) {
            try {
                ['countryId' => $countryId, 'code' => $code] = Tools::getMoloniCountryByCode($addressCode);
            } catch (APIExeption $e) {
                throw new DocumentError(
                    __('Error fetching document fiscal zone', 'moloni-on'),
                    [
                        'message' => $e->getMessage(),
                        'data' => $e->getData()
                    ]
                );
            }

            $fiscalZone = [
                'code' => $code,
                'countryId' => $countryId
            ];
        }

        if (empty($fiscalZone)) {
            $fiscalZone = $defaultValues;
        }

        $this->fiscalZone = $fiscalZone;

        return $this;
    }

    /**
     * Gets document set
     *
     * @return Documents
     *
     * @throws DocumentError
     */
    public function setDocumentSetId(): Documents
    {
        $documentSetId = Context::settings()->getInt('document_set_id');

        if ($documentSetId === 0) {
            throw new DocumentError(__('Document set missing. Please select a document set in settings.', 'moloni-on'));
        }

        $this->documentSetId = $documentSetId;

        return $this;
    }

    /**
     * Set send by email
     *
     * @param $sendByEmail
     *
     * @return $this
     */
    public function setSendEmail($sendByEmail = null): Documents
    {
        switch (true) {
            case $sendByEmail !== null:
                $this->sendEmail = (int)$sendByEmail;

                break;
            default:
                $this->sendEmail = Context::settings()->getInt('email_send');

                break;
        }

        return $this;
    }

    /**
     * Sets order products
     *
     * @return $this
     *
     * @throws DocumentError
     */
    public function setProducts(): Documents
    {
        foreach ($this->order->get_items() as $orderProduct) {
            /**
             * @var $orderProduct WC_Order_Item_Product
             */
            $newOrderProduct = new OrderProduct($orderProduct, $this->order, count($this->products), $this->fiscalZone);
            $newOrderProduct->create();

            if ($newOrderProduct->getQty() > 0) {
                if ($newOrderProduct->isService()) {
                    $this->serviceLines[] = count($this->products);
                } else {
                    $this->goodsTotal += $newOrderProduct->getOrderTotal();
                }

                $this->products[] = $newOrderProduct->mapPropsToValues();
            }
        }

        return $this;
    }

    /**
     * Sets order shipping
     *
     * @return $this
     *
     * @throws DocumentError
     */
    public function setShipping(): Documents
    {
        if ($this->order->get_shipping_method() && (float)$this->order->get_shipping_total() > 0) {
            $newOrderShipping = new OrderShipping($this->order, count($this->products), $this->fiscalZone);
            $newOrderShipping->create();

            if ($newOrderShipping->getPrice() > 0) {
                $this->serviceLines[] = count($this->products);
                $this->products[] = $newOrderShipping->mapPropsToValues();
            }
        }

        return $this;
    }

    /**
     * Sets order fees
     *
     * @return $this
     *
     * @throws DocumentError
     */
    public function setFees(): Documents
    {
        foreach ($this->order->get_fees() as $item) {
            /** @var $item WC_Order_Item_Fee */
            $feePrice = abs($item['line_total']);

            if ($feePrice > 0) {
                $newOrderFee = new OrderFees($item, count($this->products), $this->fiscalZone);
                $this->serviceLines[] = count($this->products);
                $this->products[] = $newOrderFee->create()->mapPropsToValues();
            }
        }

        return $this;
    }

    /**
     * Gets exchange info
     *
     * @return $this
     *
     * @throws DocumentError
     */
    public function setExchangeRate(): Documents
    {
        if ($this->company['currency']['iso4217'] !== $this->order->get_currency()) {

            try {
                $result = Tools::getCurrencyExchangeRate($this->company['currency']['iso4217'], $this->order->get_currency());
            } catch (APIExeption $e) {
                throw new DocumentError(
                    __('Error fetching exchange rate', 'moloni-on'),
                    [
                        'message' => $e->getMessage(),
                        'data' => $e->getData()
                    ]
                );
            }

            if (empty((float)$result['exchange'])) {
                $pair = ($this->company['currency']['iso4217'] ?? '?') . ' > ' . $this->order->get_currency();

                throw new DocumentError(__('Error fetching exchange rate', 'moloni-on') . " ($pair)");
            }

            $this->currencyExchangeId = (int)$result['currencyExchangeId'];
            $this->currencyExchangeExchange = (float)$result['exchange'];

            if (!empty($this->products) && is_array($this->products)) {
                foreach ($this->products as &$product) {
                    $product['price'] /= $this->currencyExchangeExchange;
                }
            }
        }

        return $this;
    }

    /**
     * Set use shipping information
     *
     * @param int|null $useShipping
     *
     * @return $this
     */
    public function setShippingInformation(?int $useShipping = null): Documents
    {
        switch (true) {
            case $useShipping !== null:
                $this->useShipping = $useShipping;

                break;
            default:
                $this->useShipping = Context::settings()->getInt('shipping_info');

                break;
        }

        return $this;
    }

    /**
     * Set the document Payment Method
     *
     * @return $this
     *
     * @throws DocumentError
     */
    public function setPaymentMethod(): Documents
    {
        $gateways = WC()->payment_gateways()->payment_gateways();
        $gateway = $gateways[$this->order->get_payment_method()] ?? null;

        // The order's stored title can be dynamic (e.g. "PayPal - buyer@email"); the gateway setting is stable
        $paymentMethodName = $gateway ? $gateway->get_option('title') : '';

        if (empty($paymentMethodName)) {
            $paymentMethodName = $this->order->get_payment_method_title();
        }

        $paymentMethodName = apply_filters('moloni_on_after_order_payment_setName', $paymentMethodName, $this->order);

        if (!empty($paymentMethodName)) {
            $paymentMethod = new Payment($paymentMethodName);

            if (!$paymentMethod->loadByName()) {
                $paymentMethod->create();
            }

            if ((int)$paymentMethod->payment_method_id > 0) {
                $this->payments[] = [
                    'paymentMethodId' => (int)$paymentMethod->payment_method_id,
                    'date' => gmdate('Y-m-d H:i:s'),
                    'paymentMethodName' => $paymentMethodName,
                    'value' => ((float)$this->order->get_total() - (float)$this->order->get_total_refunded())
                ];
            }
        }

        return $this;
    }

    /**
     * Set the document customer notes
     */
    public function setNotes(): void
    {
        $notes = $this->order->get_customer_order_notes();

        if (!empty($notes)) {
            foreach ($notes as $index => $note) {
                $this->notes .= $note->comment_content;
                if ($index !== count($notes) - 1) {
                    $this->notes .= '<br>';
                }
            }
        }
    }

    /**
     * Sets shipping info
     *
     * @return $this
     *
     * @throws DocumentError
     */
    public function setDelivery(): Documents
    {
        $shippingName = $this->order->get_shipping_method();

        if (empty($shippingName)) {
            return $this;
        }

        $this->deliveryUnloadZipCode = $this->order->get_shipping_postcode();

        $deliveryMethod = new DeliveryMethod($shippingName);

        if (!$deliveryMethod->loadByName()) {
            $deliveryMethod->create();
        }

        if (empty($deliveryMethod->delivery_method_id)) {
            $deliveryMethod->loadDefault();
        }

        $this->deliveryMethodId = $deliveryMethod->delivery_method_id;
        $this->deliveryLoadDate = gmdate('Y-m-d H:i:s');

        $loadSetting = Context::settings()->getInt('load_address');

        if ($loadSetting === 1) {
            $this->deliveryLoadAddress = Context::settings()->getString('load_address_custom_address');
            $this->deliveryLoadCity = Context::settings()->getString('load_address_custom_city');
            $this->deliveryLoadZipCode = Context::settings()->getString('load_address_custom_code');
            $this->deliveryLoadCountryId = Context::settings()->getInt('load_address_custom_country');
        } else {
            $this->deliveryLoadAddress = $this->company['address'];
            $this->deliveryLoadCity = $this->company['city'];
            $this->deliveryLoadZipCode = $this->company['zipCode'];
            $this->deliveryLoadCountryId = (int)$this->company['country']['countryId'];
        }

        $this->deliveryUnloadAddress = $this->order->get_shipping_address_1() . ' ' . $this->order->get_shipping_address_2();
        $this->deliveryUnloadCity = $this->order->get_shipping_city();

        try {
            ['countryId' => $countryId] = Tools::getMoloniCountryByCode($this->order->get_shipping_country());
        } catch (APIExeption $e) {
            throw new DocumentError(
                __('Error fetching country', 'moloni-on'),
                [
                    'message' => $e->getMessage(),
                    'data' => $e->getData()
                ]
            );
        }

        $this->deliveryUnloadCountryId = $countryId;

        return $this;
    }

    //          VERIFICATIONS          //

    /**
     * Checks if document should have payments
     *
     * @return bool
     */
    protected function shouldAddPayment(): bool
    {
        return DocumentTypes::hasPayments($this->documentType);
    }

    /**
     * Checks if document type can have products
     *
     * @return bool
     */
    protected function shouldAddProducts(): bool
    {
        return DocumentTypes::hasProducts($this->documentType);
    }

    /**
     * Checks if document should be closed
     *
     * @return bool
     */
    protected function shouldCloseDocument(): bool
    {
        return $this->documentStatus === DocumentStatus::CLOSED;
    }

    /**
     * Checks if document should be sent via email
     *
     * @return bool
     */
    protected function shouldSendEmail(): bool
    {
        return $this->sendEmail === Boolean::YES;
    }

    /**
     * Checks if document should have shipping information
     *
     * @return bool
     */
    protected function shouldAddShippingInformation(): bool
    {
        if (DocumentTypes::requiresDelivery($this->documentType)) {
            return true;
        }

        return $this->useShipping === Boolean::YES && DocumentTypes::hasDelivery($this->documentType);
    }
}
