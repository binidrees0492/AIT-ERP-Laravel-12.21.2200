<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProdAssignment extends Model
{
    protected $table = 'prod_assignments';
    protected $primaryKey = 'pk_assignment_id';
    public $timestamps = true;

    protected $fillable = [
        'fk_order_number',
        'fk_employee_id',
        'fk_stage_id',
        'fk_assigned_by_employee_id',
        'assigned_at',
        'notes',
        'fk_status_id',
        'completed_at',
        'fk_completed_by_employee_id',
        'unassigned_at',
        'fk_unassigned_by_employee_id',
    ];

    protected $casts = [
        'fk_employee_id' => 'integer',
        'fk_stage_id' => 'integer',
        'fk_assigned_by_employee_id' => 'integer',
        'fk_status_id' => 'integer',
        'assigned_at' => 'datetime',
        'completed_at' => 'datetime',
        'unassigned_at' => 'datetime',
    ];

    public function employee()
    {
        return $this->belongsTo(User::class, 'fk_employee_id', 'pk_employee_id');
    }

    public function assignedBy()
    {
        return $this->belongsTo(User::class, 'fk_assigned_by_employee_id', 'pk_employee_id');
    }

    public function stage()
    {
        return $this->belongsTo(ProdStage::class, 'fk_stage_id', 'pk_stage_id');
    }

    public function order()
    {
        return $this->belongsTo(OrdOrder::class, 'fk_order_number', 'pk_order_number');
    }
}
