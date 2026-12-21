<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProdStage extends Model
{
    protected $table = 'prod_stages';
    protected $primaryKey = 'pk_stage_id';
    public $timestamps = true;

    protected $fillable = [
        'stage_name',
        'fk_department_id',
        'department_ids',
        'stage_order',
        'prev_stage',
        'next_stage',
        'stage_group',
        'timeline_group',
        'is_active',
        'color_code',
        'icon_class',
        'sort_order',
        'required_prev_stages',
        'fk_default_employee_id',
        'assign_entire_dept',
        'default_department_ids',
        'default_employee_ids',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'stage_order' => 'integer',
        'prev_stage' => 'integer',
        'next_stage' => 'integer',
        'assign_entire_dept' => 'boolean',
    ];

    protected $appends = [
        'default_employee_ids_arr',
    ];

    public function department()
    {
        return $this->belongsTo(SysDepartment::class, 'fk_department_id', 'pk_department_id');
    }

    public function orderStates()
    {
        return $this->hasMany(ProdOrderState::class, 'fk_current_stage_id', 'pk_stage_id');
    }

    /**
     * Resolves all default assignee employee IDs configured for this stage.
     * Supports both default_employee_ids (JSON array or comma-separated) and legacy fk_default_employee_id.
     *
     * @return array<int>
     */
    public function getDefaultAssigneeIds(): array
    {
        $ids = [];

        if (!empty($this->default_employee_ids)) {
            $raw = $this->default_employee_ids;
            if (is_array($raw)) {
                $ids = array_map('intval', $raw);
            } elseif (is_string($raw)) {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    $ids = array_map('intval', $decoded);
                } else {
                    $parts = explode(',', $raw);
                    $ids = array_map('intval', array_map('trim', $parts));
                }
            }
        }

        if (!empty($this->fk_default_employee_id)) {
            $singleId = (int)$this->fk_default_employee_id;
            if ($singleId > 0 && !in_array($singleId, $ids, true)) {
                $ids[] = $singleId;
            }
        }

        return array_values(array_unique(array_filter($ids, fn($id) => $id > 0)));
    }

    /**
     * Accessor for default_employee_ids_arr.
     */
    public function getDefaultEmployeeIdsArrAttribute(): array
    {
        return $this->getDefaultAssigneeIds();
    }
}

