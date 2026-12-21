<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrdOrder extends Model
{
    protected $table = 'ord_orders';
    protected $primaryKey = 'pk_order_number';
    public $incrementing = false;
    protected $keyType = 'string';
    public $timestamps = true;

    protected $fillable = [
        'pk_order_number',
        'external_order_id',
        'order_date',
        'shipping_priority',
        'vendor_name',
        'vendor_email',
        'customer_name',
        'customer_email',
        'ship_to',
        'bill_to',
        'shipping_address',
        'billing_address',
        'shipping_method',
        'tracking_number',
        'order_notes',
        'order_status',
        'is_revised',
        'revision_of',
        'fulfillment_status',
        'source_filename',
        'source_file_path',
        'created_by_name',
        'updated_by_name',
        'customer_phone',
        'due_date',
        'is_active',
        'is_deleted',
        'carrier',
        'shipment_date',
        'estimated_delivery',
        'payment_received',
        'fk_primary_shipment_id',
        'materialized_amount',
        'reconciliation_status',
        'reconciliation_notes',
        'dispute_reason',
        'order_number',
        'cost_validation_exception',
        'cost_validation_justification',
        'cost_validation_difference',
        'cost_validation_saved_at',
        'cost_validation_by_emp_id',
    ];

    protected $casts = [
        'order_date' => 'date',
        'due_date' => 'date',
        'estimated_delivery' => 'date',
        'shipment_date' => 'datetime',
        'is_active' => 'boolean',
        'is_deleted' => 'boolean',
        'is_revised' => 'boolean',
        'payment_received' => 'decimal:2',
        'materialized_amount' => 'decimal:2',
        'cost_validation_difference' => 'decimal:2',
        'cost_validation_exception' => 'boolean',
    ];

    public function state()
    {
        return $this->hasOne(ProdOrderState::class, 'pk_order_number', 'pk_order_number');
    }

    public function assignments()
    {
        return $this->hasMany(ProdAssignment::class, 'fk_order_number', 'pk_order_number');
    }

    public function activeAssignments()
    {
        return $this->hasMany(ProdAssignment::class, 'fk_order_number', 'pk_order_number')
            ->where('fk_status_id', '!=', 4);
    }

    public function history()
    {
        return $this->hasMany(ProdHistory::class, 'fk_order_number', 'pk_order_number')
            ->orderBy('changed_at', 'desc');
    }

    public function items()
    {
        return $this->hasMany(OrdItem::class, 'fk_order_number', 'pk_order_number')
            ->orderBy('order_index');
    }

    public function billingDetails()
    {
        return $this->hasMany(OrdBillingDetail::class, 'fk_order_number', 'pk_order_number')
            ->orderBy('display_order');
    }

    public function images()
    {
        return $this->hasMany(OrdImage::class, 'fk_order_number', 'pk_order_number')
            ->orderBy('is_primary', 'desc')
            ->orderBy('image_index', 'asc');
    }
}
