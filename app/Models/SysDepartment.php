<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SysDepartment extends Model
{
    protected $table = 'sys_departments';
    protected $primaryKey = 'pk_department_id';
    public $timestamps = true;

    protected $fillable = [
        'department_code',
        'department_name',
        'department_description',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function employees()
    {
        return $this->hasMany(User::class, 'fk_department_id', 'pk_department_id');
    }
}
