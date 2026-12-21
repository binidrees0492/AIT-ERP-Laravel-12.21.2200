<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class MailEmail extends Model
{
    protected $table = 'mail_emails';
    protected $fillable = [
        'folder',
        'sender_name',
        'sender_email',
        'recipient_name',
        'recipient_email',
        'cc',
        'bcc',
        'subject',
        'body_html',
        'body_text',
        'is_read',
        'is_flagged',
        'has_attachments',
        'attachments_json',
        'priority',
        'sent_at',
    ];

    protected $casts = [
        'is_read' => 'boolean',
        'is_flagged' => 'boolean',
        'has_attachments' => 'boolean',
        'attachments_json' => 'array',
        'sent_at' => 'datetime',
    ];

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(MailTag::class, 'mail_email_tags', 'email_id', 'tag_id');
    }
}
