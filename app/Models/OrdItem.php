<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrdItem extends Model
{
    protected $table = 'ord_items';
    protected $primaryKey = 'pk_item_id';
    public $timestamps = true;

    protected $fillable = [
        'fk_order_number',
        'order_index',
        'sku',
        'product_name',
        'product_option',
        'product_description',
        'unit_cost',
        'total_cost',
        'qty_ordered',
        'qty_shipped',
        'qty_backordered',
        'qty_cancelled',
        'product_url',
        'image_names',
        'item_notes',
        'source_row',
        'fk_fulfillment_status_id',
        'order_number',
    ];

    protected $casts = [
        'unit_cost' => 'decimal:2',
        'total_cost' => 'decimal:2',
        'qty_ordered' => 'integer',
        'qty_shipped' => 'integer',
        'qty_backordered' => 'integer',
        'qty_cancelled' => 'integer',
        'order_index' => 'integer',
        'source_row' => 'integer',
        'fk_fulfillment_status_id' => 'integer',
    ];

    public function order()
    {
        return $this->belongsTo(OrdOrder::class, 'fk_order_number', 'pk_order_number');
    }

    public function images()
    {
        return $this->hasMany(OrdImage::class, 'fk_item_id', 'pk_item_id')
            ->orderBy('is_primary', 'desc')
            ->orderBy('image_index', 'asc');
    }
}
