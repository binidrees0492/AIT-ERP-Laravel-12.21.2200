<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SysRole extends Model
{
    protected $table = 'sys_roles';
    protected $primaryKey = 'pk_role_id';
    public $timestamps = true;

    protected $fillable = [
        'role_key',
        'role_name',
        'role_description',
        'hierarchy_level',
        'is_active',
        'is_system',
    ];

    protected $casts = [
        'hierarchy_level' => 'integer',
        'is_active' => 'boolean',
        'is_system' => 'boolean',
    ];

    public function employees()
    {
        return $this->hasMany(User::class, 'fk_role_id', 'pk_role_id');
    }
}
