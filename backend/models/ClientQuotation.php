<?php

namespace backend\models;

use backend\components\GuardedAttributes;
use Yii;
use yii\db\ActiveRecord;

/**
 * ActiveRecord for `client_quotation` (merged from delivery DB).
 *
 * @property int         $id
 * @property int|null    $client_id
 * @property int|null    $lead_id   lead this quotation was made for
 * @property int|null    $parent_id
 * @property string      $quote_no
 * @property string|null $version
 * @property string      $quote_date
 * @property string      $estimation_cost
 * @property string      $address              billing address (from the client)
 * @property int         $ship_same_as_billing  1 = ship to the billing address
 * @property string|null $shipping_address     site / delivery address when not the billing address
 * @property int         $quoted_by
 * @property int|null    $alternate_quote_by
 * @property int         $quote_for       1=Software, 2=Hardware, 3=Hardware+Software
 * @property string|null $project_name
 * @property string      $created_at
 * @property string      $modified_at
 * @property string|null $cancel_reason
 * @property string|null $alter_reason
 * @property int         $completed_status 0=open, 1=completed (set via Complete Quote action)
 * @property int         $status          0=inactive, 1=active, 2=cancelled
 *
 * @property ClientModel           $client
 * @property ClientQuotationFile[] $files
 * @property PoDetail[]            $poDetails
 * @property ClientQuotation[]     $children
 * @property ClientQuotation       $parent
 */
class ClientQuotation extends ActiveRecord
{
    use GuardedAttributes;

    /** Set by the controller, never by the form. */
    protected static function guardedAttributes(): array
    {
        return ['status', 'completed_status', 'parent_id', 'quote_no', 'quoted_by', 'created_at', 'modified_at', 'cancel_reason',
            // set by the server from the line items / status actions
            'quote_status', 'sub_total', 'discount_total', 'taxable_total', 'gst_total', 'grand_total', 'invoice_id'];
    }

    /** Deployment type values for `deployment_type`. */
    /** Sales status of the quote (quote_status). "Expired" is shown when a Draft/Sent quote is past valid_until. */
    public const QS_DRAFT    = 1;
    public const QS_SENT     = 2;
    public const QS_ACCEPTED = 3;
    public const QS_REJECTED = 4;
    public const QS_INVOICED = 5;

    /** Default terms and notes for new quotes (Green Divine's own wording). */
    public const DEFAULT_TERMS = "70% advance payment for dispatch of the material.\n30% payment on the day the work is completed (against the invoice).\nPrices are valid until the date shown on this quotation.";
    public const DEFAULT_NOTES = "Includes cutting and laying.\nIncludes fixing labour.";

    public const DEPLOYMENT = 1;
    public const TRIAL      = 2;

    public static function deploymentTypeOptions(): array
    {
        return [
            self::DEPLOYMENT => 'Deployment',
            self::TRIAL      => 'Trial',
        ];
    }

    /** True when this quote is a Trial (estimation cost is optional). */
    public function isTrial(): bool
    {
        return (int) $this->deployment_type === self::TRIAL;
    }

    public static function tableName(): string
    {
        return 'client_quotation';
    }

    public function rules(): array
    {
        return [
            [['client_id', 'parent_id'], 'default', 'value' => null],
            [['completed_status'], 'default', 'value' => 0],
            [['deployment_type'], 'default', 'value' => self::DEPLOYMENT],
            [['client_id', 'parent_id', 'quoted_by', 'alternate_quote_by', 'quote_for', 'completed_status', 'status', 'deployment_type', 'lead_id'], 'integer'],
            [['deployment_type'], 'in', 'range' => [self::DEPLOYMENT, self::TRIAL]],
            [['quote_no', 'quote_date', 'quoted_by', 'quote_for', 'created_at',
              'client_id', 'project_name', 'modified_at', 'status', 'address'], 'required'],
            // Estimation cost is mandatory for a Deployment, optional for a Trial.
            [
                ['estimation_cost'], 'required',
                'when' => fn($m) => (int) $m->deployment_type !== self::TRIAL && !\backend\components\Crm::simple(),
                'whenClient' => \backend\components\Crm::simple() ? 'function(){ return false; }' : "function(attribute, value){
                    return $('#clientquotation-deployment_type').val() != '" . self::TRIAL . "';
                }",
            ],
            [
                ['alter_reason'], 'required',
                'when' => fn($m) => !empty($m->parent_id),
                'whenClient' => "function(attribute,value){
                    var p = $('#clientquotation-parent_id');
                    return p.length > 0 && p.val() !== '' && p.val() !== '0';
                }",
            ],
            [['quote_date', 'created_at', 'modified_at'], 'safe'],
            [['valid_until'], 'date', 'format' => 'php:Y-m-d', 'message' => 'Enter a valid date (YYYY-MM-DD).'],
            [['valid_until'], 'default', 'value' => null],
            [['valid_until'], 'compare', 'compareAttribute' => 'quote_date', 'operator' => '>=', 'type' => 'string', 'skipOnEmpty' => true,
                'message' => 'Valid until cannot be before the quote date.', 'when' => fn($m) => (string)$m->quote_date !== ''],
            [['tax_mode'], 'in', 'range' => [1, 2, 3]],
            [['include_images'], 'default', 'value' => 0],
            [['include_images'], 'boolean'],
            [['address', 'shipping_address'], 'trim'],
            [['address'], 'string', 'max' => 500],
            [['shipping_address'], 'string', 'max' => 1000],
            [['ship_same_as_billing'], 'default', 'value' => 1],
            [['ship_same_as_billing'], 'boolean'],
            [
                ['shipping_address'], 'required',
                'when' => fn($m) => !(int)$m->ship_same_as_billing,
                'whenClient' => "function(){ return !$('#clientquotation-ship_same_as_billing').is(':checked'); }",
                'message' => 'Enter the shipping address, or tick "Same as billing address".',
            ],
            [['terms', 'notes'], 'trim'],
            [['terms', 'notes'], 'string', 'max' => 5000],
            [['quote_no'], 'string', 'max' => 50],
            [['cancel_reason', 'version', 'alter_reason'], 'string', 'max' => 500],
            [['quote_no'], 'unique', 'message' => 'Quotation number must be unique.'],
            [['estimation_cost'], 'integer', 'min' => 1, 'max' => 999999999, 'tooSmall' => 'Estimation cost must be greater than 0.'],
            [['project_name'], 'string', 'max' => 255],
            [['client_id'],           'exist', 'skipOnError' => true, 'targetClass' => ClientModel::class,     'targetAttribute' => ['client_id' => 'id']],
            [['parent_id'],           'exist', 'skipOnError' => true, 'targetClass' => self::class,            'targetAttribute' => ['parent_id' => 'id']],
            [['alternate_quote_by'],  'exist', 'skipOnError' => true, 'targetClass' => User::class,            'targetAttribute' => ['alternate_quote_by' => 'user_id']],
        ];
    }

    public function attributeLabels(): array
    {
        return [
            'id' => 'ID',
            'client_id' => 'Client Name',
            'parent_id' => 'Parent ID',
            'quote_no' => 'Quote No',
            'quote_date' => 'Quote Date',
            'estimation_cost' => 'Estimation Cost',
            'deployment_type' => 'Deployment Type',
            'quoted_by' => 'Quoted By',
            'quote_for' => 'Quote For',
            'project_name' => 'Project Name',
            'created_at' => 'Created At',
            'modified_at' => 'Modified At',
            'status' => 'Status',
            'address' => 'Billing address',
            'ship_same_as_billing' => 'Shipping address same as billing address',
            'shipping_address' => 'Shipping address',
            'cancel_reason' => 'Cancel Reason',
            'version' => 'Version',
            'alter_reason' => 'Alter Reason',
            'alternate_quote_by' => 'Additional Quote By',
            'quote_status' => 'Quote Status',
            'valid_until' => 'Valid Until',
            'tax_mode' => 'GST Type',
            'terms' => 'Terms & Conditions',
            'notes' => 'Notes',
            'include_images' => 'Include product images',
        ];
    }

    /** Billing address always comes from the client record (when the client has one saved). */
    public function beforeValidate(): bool
    {
        if ($this->client_id && ($client = ClientModel::findOne((int)$this->client_id))) {
            $addr = trim((string)$client->address);
            if ($addr !== '') {
                $this->address = mb_substr($addr, 0, 500);
            }
        }
        return parent::beforeValidate();
    }

    public function beforeSave($insert): bool
    {
        // Ticked "same as billing": no separate shipping address is kept.
        if ((int)$this->ship_same_as_billing || trim((string)$this->shipping_address) === '') {
            $this->ship_same_as_billing = 1;
            $this->shipping_address     = null;
        }
        return parent::beforeSave($insert);
    }

    /** Where the goods go:the shipping address, or the billing address when they are the same. */
    public function getShipToAddress(): string
    {
        $ship = trim((string)$this->shipping_address);
        return (!(int)$this->ship_same_as_billing && $ship !== '') ? $ship : trim((string)$this->address);
    }

    /** True when the quote ships somewhere other than the billing address. */
    public function shipsElsewhere(): bool
    {
        return !(int)$this->ship_same_as_billing && trim((string)$this->shipping_address) !== '';
    }

    public static function quoteStatusOptions(): array
    {
        return [self::QS_DRAFT => 'Draft', self::QS_SENT => 'Sent', self::QS_ACCEPTED => 'Accepted', self::QS_REJECTED => 'Rejected', self::QS_INVOICED => 'Invoiced'];
    }

    /** Draft / Sent quote past its validity date. */
    public function isExpired(): bool
    {
        return in_array((int)$this->quote_status, [self::QS_DRAFT, self::QS_SENT], true) && $this->valid_until && $this->valid_until < date('Y-m-d');
    }

    /** [label, tone] for the status pill. */
    public function getQuoteStatusPill(): array
    {
        if ($this->isExpired()) {
            return ['Expired', 'neutral'];
        }
        return match ((int)$this->quote_status) {
            self::QS_SENT     => ['Sent', 'accent'],
            self::QS_ACCEPTED => ['Accepted', 'success'],
            self::QS_REJECTED => ['Rejected', 'danger'],
            self::QS_INVOICED => $this->hasProforma() ? ['Proforma', 'accent'] : ['Invoiced', 'success'],
            default           => ['Draft', 'warning'],
        };
    }

    /** Linked to a proforma that is not yet a tax invoice. */
    public function hasProforma(): bool
    {
        return (int)$this->quote_status === self::QS_INVOICED && $this->invoice_id
            && (int)($this->invoice->invoice_role ?? 0) === Invoice::ROLE_PROFORMA;
    }

    public function hasItems(): bool
    {
        return $this->getItems()->exists();
    }

    public function getItems(): \yii\db\ActiveQuery
    {
        return $this->hasMany(ClientQuotationItem::class, ['quote_id' => 'id'])->orderBy(['sort_order' => SORT_ASC, 'id' => SORT_ASC]);
    }

    /**
     * Catalogue products picked on this quotation's lines, each once, in line order,
     * with their images loaded (for the PDF's Products page). Products removed from
     * the catalogue later are still included: the quotation already offered them.
     *
     * @return Product[]
     */
    public function getQuotedProducts(): array
    {
        // Uses the loaded relation, so an unsaved preview with populated items works too.
        return Product::listForPdf(array_map(fn($i) => $i->product_id, $this->items));
    }

    public function getInvoice(): \yii\db\ActiveQuery
    {
        return $this->hasOne(Invoice::class, ['id' => 'invoice_id']);
    }

    public function getClient(): \yii\db\ActiveQuery
    {
        return $this->hasOne(ClientModel::class, ['id' => 'client_id']);
    }

    /** The lead this quotation was made for. */
    public function getLead(): \yii\db\ActiveQuery
    {
        return $this->hasOne(Lead::class, ['id' => 'lead_id']);
    }

    /** Invoices raised from this quotation (drafts included). */
    public function getInvoices(): \yii\db\ActiveQuery
    {
        return $this->hasMany(Invoice::class, ['quotation_id' => 'id'])->andWhere(['invoice.status' => [1, -1]])->orderBy(['invoice.id' => SORT_DESC]);
    }

    public function getFiles(): \yii\db\ActiveQuery
    {
        return $this->hasMany(ClientQuotationFile::class, ['quote_id' => 'id'])
                    ->andOnCondition(['status' => 1]);
    }

    public function getChildren(): \yii\db\ActiveQuery
    {
        return $this->hasMany(self::class, ['parent_id' => 'id']);
    }

    public function getParent(): \yii\db\ActiveQuery
    {
        return $this->hasOne(self::class, ['id' => 'parent_id']);
    }

    public function getPoDetails(): \yii\db\ActiveQuery
    {
        return $this->hasMany(PoDetail::class, ['quote_id' => 'id'])
                    ->andOnCondition(['po_details.status' => 1]);
    }
}
