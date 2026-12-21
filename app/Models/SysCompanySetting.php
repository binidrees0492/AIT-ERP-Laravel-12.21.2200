<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SysCompanySetting extends Model
{
    protected $table = 'sys_company_settings';
    protected $primaryKey = 'setting_key';
    public $incrementing = false;
    protected $keyType = 'string';
    public $timestamps = false;

    protected $fillable = [
        'setting_key',
        'setting_value',
        'setting_group',
        'updated_at',
        'updated_by',
    ];

    /**
     * Retrieve a setting by key with a fallback default.
     */
    public static function get(string $key, ?string $default = null): ?string
    {
        try {
            $setting = static::find($key);
            return $setting ? $setting->setting_value : $default;
        } catch (\Throwable $e) {
            return $default;
        }
    }

    /**
     * Set or update a setting by key.
     */
    public static function set(string $key, ?string $value, string $group = 'general', ?int $updatedBy = null): void
    {
        static::updateOrCreate(
            ['setting_key' => $key],
            [
                'setting_value' => $value,
                'setting_group' => $group,
                'updated_at' => now(),
                'updated_by' => $updatedBy,
            ]
        );
    }

    /**
     * Return all settings as a key-value dictionary.
     */
    public static function allKeyValues(): array
    {
        try {
            return static::pluck('setting_value', 'setting_key')->toArray();
        } catch (\Throwable $e) {
            return [];
        }
    }
}
