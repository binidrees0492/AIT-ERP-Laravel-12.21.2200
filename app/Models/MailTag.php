<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class MailTag extends Model
{
    protected $table = 'mail_tags';
    protected $fillable = [
        'tag_name',
        'tag_color',
        'tag_bg',
        'icon',
        'is_notify_alert',
        'description',
    ];

    protected $casts = [
        'is_notify_alert' => 'boolean',
    ];

    public function emails(): BelongsToMany
    {
        return $this->belongsToMany(MailEmail::class, 'mail_email_tags', 'tag_id', 'email_id');
    }
}
