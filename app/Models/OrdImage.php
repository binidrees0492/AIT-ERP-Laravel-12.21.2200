<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrdImage extends Model
{
    protected $table = 'ord_images';
    protected $primaryKey = 'pk_image_id';
    public $timestamps = true;

    protected $fillable = [
        'fk_order_number',
        'fk_item_id',
        'image_filename',
        'image_path',
        'image_index',
        'file_type',
        'is_primary',
        'image_size',
        'image_width',
        'image_height',
        'order_number',
        'item_id',
    ];

    protected $casts = [
        'fk_item_id' => 'integer',
        'image_index' => 'integer',
        'is_primary' => 'boolean',
        'image_size' => 'integer',
        'image_width' => 'integer',
        'image_height' => 'integer',
    ];

    public function order()
    {
        return $this->belongsTo(OrdOrder::class, 'fk_order_number', 'pk_order_number');
    }

    public function item()
    {
        return $this->belongsTo(OrdItem::class, 'fk_item_id', 'pk_item_id');
    }
}
