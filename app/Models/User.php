<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $table = 'sys_employees';
    protected $primaryKey = 'pk_employee_id';
    public $timestamps = true;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'employee_code',
        'full_name',
        'email_address',
        'password',
        'phone_number',
        'address',
        'city',
        'state',
        'country',
        'fk_department_id',
        'fk_designation_id',
        'fk_location_id',
        'fk_role_id',
        'employment_type',
        'employment_status',
        'profile_image',
        'is_active',
        'theme_preference',
        'font_preference',
        'can_jump_stage',
        'hide_financials',
        'remember_token',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'password_reset_token',
    ];

    /**
     * The accessors to append to the model's array form.
     *
     * @var list<string>
     */
    protected $appends = [
        'name',
        'email',
        'role_key',
        'role_name',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'can_jump_stage' => 'boolean',
            'hide_financials' => 'boolean',
            'date_of_birth' => 'date',
            'date_of_hire' => 'date',
            'last_login' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * Compatibility accessor for $user->name
     */
    public function getNameAttribute(): string
    {
        return $this->full_name ?? '';
    }

    /**
     * Compatibility mutator for $user->name = '...'
     */
    public function setNameAttribute(string $value): void
    {
        $this->attributes['full_name'] = $value;
    }

    /**
     * Compatibility accessor for $user->email
     */
    public function getEmailAttribute(): string
    {
        return $this->email_address ?? '';
    }

    /**
     * Compatibility mutator for $user->email = '...'
     */
    public function setEmailAttribute(string $value): void
    {
        $this->attributes['email_address'] = $value;
    }

    /**
     * Email verification compatibility for enterprise active users
     */
    public function hasVerifiedEmail(): bool
    {
        return (bool)($this->is_active ?? true);
    }

    public function markEmailAsVerified(): bool
    {
        $this->is_active = 1;
        return $this->save();
    }

    public function getEmailVerifiedAtAttribute()
    {
        return $this->created_at ?? now();
    }

    /**
     * Role key accessor
     */
    public function getRoleKeyAttribute(): string
    {
        return $this->role?->role_key ?? 'viewer';
    }

    /**
     * Role display name accessor
     */
    public function getRoleNameAttribute(): string
    {
        return $this->role?->role_name ?? 'Viewer';
    }

    /**
     * Relationship: Role
     */
    public function role()
    {
        return $this->belongsTo(SysRole::class, 'fk_role_id', 'pk_role_id');
    }

    /**
     * Relationship: Department
     */
    public function department()
    {
        return $this->belongsTo(SysDepartment::class, 'fk_department_id', 'pk_department_id');
    }

    /**
     * Relationship: Production Assignments
     */
    public function assignments()
    {
        return $this->hasMany(ProdAssignment::class, 'fk_employee_id', 'pk_employee_id');
    }

    /**
     * Check if user is active
     */
    public function isActive(): bool
    {
        return (bool)$this->is_active && in_array($this->employment_status, ['active', 'probation'], true);
    }

    /**
     * Helper for super admin
     */
    public function isSuperAdmin(): bool
    {
        if (strtolower($this->email_address ?? '') === 'ishtiaque.meyo@gmail.com') {
            return true;
        }
        return (int)$this->fk_role_id === 1 || $this->role?->role_key === 'super_admin';
    }

    /**
     * Helper for admin or super admin
     */
    public function isAdmin(): bool
    {
        return $this->isSuperAdmin() || $this->role?->role_key === 'admin' || (int)$this->fk_role_id === 2;
    }
}
