<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProdHistory extends Model
{
    protected $table = 'prod_history';
    protected $primaryKey = 'pk_history_id';
    public $timestamps = false;

    protected $fillable = [
        'fk_order_number',
        'fk_action_id',
        'fk_stage_id',
        'fk_assignment_id',
        'fk_note_id',
        'fk_attachment_id',
        'attachments',
        'fk_changed_by_employee_id',
        'description',
        'changed_at',
        'order_number',
    ];

    protected $casts = [
        'fk_action_id' => 'integer',
        'fk_stage_id' => 'integer',
        'fk_assignment_id' => 'integer',
        'fk_changed_by_employee_id' => 'integer',
        'changed_at' => 'datetime',
    ];

    public function order()
    {
        return $this->belongsTo(OrdOrder::class, 'fk_order_number', 'pk_order_number');
    }

    public function stage()
    {
        return $this->belongsTo(ProdStage::class, 'fk_stage_id', 'pk_stage_id');
    }

    public function changedBy()
    {
        return $this->belongsTo(User::class, 'fk_changed_by_employee_id', 'pk_employee_id');
    }
}
