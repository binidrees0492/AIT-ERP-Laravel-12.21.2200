<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProdOrderState extends Model
{
    protected $table = 'prod_order_state';
    protected $primaryKey = 'pk_order_number';
    public $incrementing = false;
    protected $keyType = 'string';
    public $timestamps = false;

    protected $fillable = [
        'pk_order_number',
        'fk_current_stage_id',
        'updated_at',
        'fk_updated_by_employee_id',
        'order_number',
        'current_stage_id',
    ];

    protected $casts = [
        'fk_current_stage_id' => 'integer',
        'fk_updated_by_employee_id' => 'integer',
        'updated_at' => 'datetime',
    ];

    public function order()
    {
        return $this->belongsTo(OrdOrder::class, 'pk_order_number', 'pk_order_number');
    }

    public function stage()
    {
        return $this->belongsTo(ProdStage::class, 'fk_current_stage_id', 'pk_stage_id');
    }

    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'fk_updated_by_employee_id', 'pk_employee_id');
    }
}
