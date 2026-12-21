<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrdBillingDetail extends Model
{
    protected $table = 'ord_billing_details';
    protected $primaryKey = 'pk_billing_detail_id';
    public $timestamps = true;

    protected $fillable = [
        'fk_order_number',
        'billing_type',
        'billing_value',
        'billing_text',
        'display_order',
        'order_number',
    ];

    protected $casts = [
        'billing_value' => 'decimal:2',
        'display_order' => 'integer',
    ];

    public function order()
    {
        return $this->belongsTo(OrdOrder::class, 'fk_order_number', 'pk_order_number');
    }
}
