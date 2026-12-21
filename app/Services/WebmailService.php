<?php

namespace App\Services;

use App\Models\MailEmail;
use App\Models\MailTag;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class WebmailService
{
    /**
     * Get paginated/filtered emails list
     */
    public function getEmails(array $filters = []): array
    {
        $folder = $filters['folder'] ?? 'inbox';
        $search = trim($filters['search'] ?? '');
        $filterType = $filters['filter'] ?? 'all'; // all, unread, flagged, with_attachments
        $tagId = !empty($filters['tag_id']) ? (int)$filters['tag_id'] : null;

        $query = MailEmail::with('tags')
            ->where('folder', $folder);

        if (!empty($search)) {
            $query->where(function ($q) use ($search) {
                $q->where('subject', 'like', "%{$search}%")
                    ->orWhere('sender_name', 'like', "%{$search}%")
                    ->orWhere('sender_email', 'like', "%{$search}%")
                    ->orWhere('body_text', 'like', "%{$search}%");
            });
        }

        if ($filterType === 'unread') {
            $query->where('is_read', false);
        } elseif ($filterType === 'flagged') {
            $query->where('is_flagged', true);
        } elseif ($filterType === 'attachments') {
            $query->where('has_attachments', true);
        }

        if ($tagId) {
            $query->whereHas('tags', function ($t) use ($tagId) {
                $t->where('mail_tags.id', $tagId);
            });
        }

        $emails = $query->orderBy('sent_at', 'desc')
            ->orderBy('id', 'desc')
            ->get();

        // Calculate folder counts
        $counts = [
            'inbox' => MailEmail::where('folder', 'inbox')->count(),
            'inbox_unread' => MailEmail::where('folder', 'inbox')->where('is_read', false)->count(),
            'sent' => MailEmail::where('folder', 'sent')->count(),
            'drafts' => MailEmail::where('folder', 'drafts')->count(),
            'archive' => MailEmail::where('folder', 'archive')->count(),
            'trash' => MailEmail::where('folder', 'trash')->count(),
            'junk' => MailEmail::where('folder', 'junk')->count(),
            'flagged' => MailEmail::where('is_flagged', true)->count(),
        ];

        return [
            'emails' => $emails->map(fn($e) => $this->formatEmail($e))->toArray(),
            'counts' => $counts,
        ];
    }

    /**
     * Get single email by ID
     */
    public function getEmailById(int $id): ?array
    {
        $email = MailEmail::with('tags')->find($id);
        if (!$email) return null;

        // Automatically mark as read if not read
        if (!$email->is_read) {
            $email->update(['is_read' => true]);
        }

        return $this->formatEmail($email);
    }

    /**
     * Send / Compose Email
     */
    public function sendEmail(array $data, ?User $user = null): array
    {
        $senderName = $user?->name ?: 'AIT Operations';
        $senderEmail = $user?->email ?: 'operations@aitcovers.com';

        $email = MailEmail::create([
            'folder' => 'sent',
            'sender_name' => $senderName,
            'sender_email' => $senderEmail,
            'recipient_name' => $data['recipient_name'] ?? $data['recipient_email'],
            'recipient_email' => $data['recipient_email'],
            'cc' => $data['cc'] ?? null,
            'bcc' => $data['bcc'] ?? null,
            'subject' => $data['subject'],
            'body_text' => strip_tags($data['body'] ?? ''),
            'body_html' => $data['body'] ?? '',
            'is_read' => true,
            'is_flagged' => !empty($data['is_flagged']),
            'has_attachments' => !empty($data['attachments']),
            'attachments_json' => !empty($data['attachments']) ? $data['attachments'] : null,
            'priority' => $data['priority'] ?? 'normal',
            'sent_at' => now(),
        ]);

        if (!empty($data['tag_ids'])) {
            $email->tags()->sync($data['tag_ids']);
        }

        return $this->formatEmail($email->load('tags'));
    }

    /**
     * Toggle read status
     */
    public function toggleRead(int $id, ?bool $status = null): bool
    {
        $email = MailEmail::find($id);
        if (!$email) return false;

        $email->is_read = $status !== null ? $status : !$email->is_read;
        return $email->save();
    }

    /**
     * Toggle flag / importance
     */
    public function toggleFlag(int $id, ?bool $status = null): bool
    {
        $email = MailEmail::find($id);
        if (!$email) return false;

        $email->is_flagged = $status !== null ? $status : !$email->is_flagged;
        return $email->save();
    }

    /**
     * Move to folder (trash, archive, inbox, etc.)
     */
    public function moveFolder(int $id, string $folder): bool
    {
        $email = MailEmail::find($id);
        if (!$email) return false;

        $email->folder = $folder;
        return $email->save();
    }

    /**
     * Assign tags to email
     */
    public function saveEmailTags(int $id, array $tagIds): bool
    {
        $email = MailEmail::find($id);
        if (!$email) return false;

        $email->tags()->sync($tagIds);
        return true;
    }

    /**
     * Get all mail tags with counts
     */
    public function getTags(): array
    {
        $tags = MailTag::withCount('emails')->orderBy('tag_name')->get();
        return $tags->map(function ($t) {
            return [
                'id' => $t->id,
                'name' => $t->tag_name,
                'color' => $t->tag_color,
                'bg' => $t->tag_bg,
                'icon' => $t->icon,
                'is_notify_alert' => (bool)$t->is_notify_alert,
                'description' => $t->description,
                'emails_count' => $t->emails_count,
            ];
        })->toArray();
    }

    /**
     * Create or update a tag
     */
    public function saveTag(array $data, ?int $id = null): array
    {
        $payload = [
            'tag_name' => $data['tag_name'],
            'tag_color' => $data['tag_color'] ?? '#4f46e5',
            'tag_bg' => $data['tag_bg'] ?? '#eef2ff',
            'icon' => $data['icon'] ?? 'fa-tag',
            'is_notify_alert' => !empty($data['is_notify_alert']),
            'description' => $data['description'] ?? null,
        ];

        if ($id) {
            $tag = MailTag::findOrFail($id);
            $tag->update($payload);
        } else {
            $tag = MailTag::create($payload);
        }

        return [
            'id' => $tag->id,
            'name' => $tag->tag_name,
            'color' => $tag->tag_color,
            'bg' => $tag->tag_bg,
            'icon' => $tag->icon,
            'is_notify_alert' => (bool)$tag->is_notify_alert,
            'description' => $tag->description,
        ];
    }

    /**
     * Email Analytics & Tag Notification Dashboard Telemetry
     */
    public function getEmailDashboard(): array
    {
        $totalInbox = MailEmail::where('folder', 'inbox')->count();
        $unreadInbox = MailEmail::where('folder', 'inbox')->where('is_read', false)->count();
        $flaggedCount = MailEmail::where('is_flagged', true)->count();

        // Emails with tags configured for notification alerts
        $alertEmailsQuery = MailEmail::with('tags')
            ->whereHas('tags', function ($t) {
                $t->where('is_notify_alert', true);
            })
            ->where('folder', '!=', 'trash')
            ->orderBy('sent_at', 'desc');

        $totalAlertsCount = (clone $alertEmailsQuery)->count();
        $unreadAlertsCount = (clone $alertEmailsQuery)->where('is_read', false)->count();
        $recentAlertEmails = $alertEmailsQuery->take(10)->get();

        // Tag breakdown
        $tagBreakdown = DB::table('mail_tags as t')
            ->leftJoin('mail_email_tags as et', 't.id', '=', 'et.tag_id')
            ->select(
                't.id',
                't.tag_name',
                't.tag_color',
                't.tag_bg',
                't.icon',
                't.is_notify_alert',
                DB::raw('COUNT(et.email_id) as total_emails')
            )
            ->groupBy('t.id', 't.tag_name', 't.tag_color', 't.tag_bg', 't.icon', 't.is_notify_alert')
            ->orderBy('total_emails', 'desc')
            ->get();

        return [
            'kpis' => [
                'total_inbox' => $totalInbox,
                'unread_inbox' => $unreadInbox,
                'flagged_count' => $flaggedCount,
                'total_tag_alerts' => $totalAlertsCount,
                'unread_tag_alerts' => $unreadAlertsCount,
            ],
            'alert_emails' => $recentAlertEmails->map(fn($e) => $this->formatEmail($e))->toArray(),
            'tags' => $tagBreakdown->toArray(),
        ];
    }

    /**
     * Helper to format email object
     */
    protected function formatEmail(MailEmail $email): array
    {
        $initials = 'U';
        if (!empty($email->sender_name)) {
            $parts = explode(' ', trim($email->sender_name));
            $initials = strtoupper(substr($parts[0], 0, 1) . (isset($parts[1]) ? substr($parts[1], 0, 1) : ''));
        }

        $snippet = mb_strimwidth(strip_tags($email->body_text ?: $email->body_html ?: ''), 0, 110, '...');

        $timeAgo = $email->sent_at ? $email->sent_at->diffForHumans() : $email->created_at->diffForHumans();
        $formattedDate = $email->sent_at ? $email->sent_at->format('M d, Y h:i A') : $email->created_at->format('M d, Y h:i A');

        return [
            'id' => $email->id,
            'folder' => $email->folder,
            'sender_name' => $email->sender_name,
            'sender_email' => $email->sender_email,
            'sender_initials' => $initials,
            'recipient_name' => $email->recipient_name,
            'recipient_email' => $email->recipient_email,
            'cc' => $email->cc,
            'bcc' => $email->bcc,
            'subject' => $email->subject,
            'snippet' => $snippet,
            'body_html' => $email->body_html,
            'body_text' => $email->body_text,
            'is_read' => (bool)$email->is_read,
            'is_flagged' => (bool)$email->is_flagged,
            'has_attachments' => (bool)$email->has_attachments,
            'attachments' => is_array($email->attachments_json) ? $email->attachments_json : (json_decode($email->attachments_json ?? '[]', true) ?: []),
            'priority' => $email->priority,
            'sent_at' => $email->sent_at?->toIso8601String(),
            'time_ago' => $timeAgo,
            'formatted_date' => $formattedDate,
            'tags' => $email->tags->map(function ($t) {
                return [
                    'id' => $t->id,
                    'name' => $t->tag_name,
                    'color' => $t->tag_color,
                    'bg' => $t->tag_bg,
                    'icon' => $t->icon,
                    'is_notify_alert' => (bool)$t->is_notify_alert,
                ];
            })->toArray(),
        ];
    }
}
