<?php

namespace App\Http\Controllers;

use App\Services\AuthorizationService;
use App\Services\WebmailService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class WebmailController extends Controller
{
    public function __construct(
        protected WebmailService $service
    ) {}

    /**
     * Webmail & Outlook Mail Suite Workspace
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        if (!AuthorizationService::canAccessModule($user, 'webmail')) {
            abort(403, 'Unauthorized: Access to Webmail is restricted on your account.');
        }

        $folder = $request->query('folder', 'inbox');
        $search = $request->query('search', '');
        $filter = $request->query('filter', 'all');
        $tagId = $request->query('tag_id');

        $data = $this->service->getEmails([
            'folder' => $folder,
            'search' => $search,
            'filter' => $filter,
            'tag_id' => $tagId,
        ]);

        $tags = $this->service->getTags();
        $dashboard = $this->service->getEmailDashboard();

        return Inertia::render('Webmail/Index', [
            'initial_emails' => $data['emails'],
            'folder_counts' => $data['counts'],
            'tags' => $tags,
            'dashboard' => $dashboard,
            'current_folder' => $folder,
            'filters' => [
                'folder' => $folder,
                'search' => $search,
                'filter' => $filter,
                'tag_id' => $tagId,
            ],
            'can_send' => AuthorizationService::canUser($user, 'webmail', 'create'),
        ]);
    }

    /**
     * AJAX: Get emails with filters
     */
    public function apiEmails(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!AuthorizationService::canAccessModule($user, 'webmail')) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $data = $this->service->getEmails($request->only(['folder', 'search', 'filter', 'tag_id']));
        return response()->json([
            'success' => true,
            'emails' => $data['emails'],
            'counts' => $data['counts'],
        ]);
    }

    /**
     * AJAX: Get single email details
     */
    public function apiEmail(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (!AuthorizationService::canAccessModule($user, 'webmail')) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $email = $this->service->getEmailById($id);
        if (!$email) {
            return response()->json(['error' => 'Email not found'], 404);
        }

        return response()->json([
            'success' => true,
            'email' => $email,
        ]);
    }

    /**
     * AJAX: Send / Compose new message
     */
    public function apiSend(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!AuthorizationService::canUser($user, 'webmail', 'create')) {
            return response()->json(['error' => 'Permission denied to send messages.'], 403);
        }

        $data = $request->validate([
            'recipient_email' => 'required|email|max:150',
            'recipient_name' => 'nullable|string|max:150',
            'cc' => 'nullable|string|max:255',
            'bcc' => 'nullable|string|max:255',
            'subject' => 'required|string|max:255',
            'body' => 'required|string',
            'priority' => 'nullable|string|in:low,normal,high',
            'is_flagged' => 'nullable|boolean',
            'tag_ids' => 'nullable|array',
            'attachments' => 'nullable|array',
        ]);

        $email = $this->service->sendEmail($data, $user);

        return response()->json([
            'success' => true,
            'message' => 'Email sent successfully via Outlook Relay.',
            'email' => $email,
        ]);
    }

    /**
     * AJAX: Toggle read state
     */
    public function apiToggleRead(Request $request, int $id): JsonResponse
    {
        $status = $request->has('is_read') ? (bool)$request->input('is_read') : null;
        $success = $this->service->toggleRead($id, $status);

        return response()->json(['success' => $success]);
    }

    /**
     * AJAX: Toggle flag / importance
     */
    public function apiToggleFlag(Request $request, int $id): JsonResponse
    {
        $status = $request->has('is_flagged') ? (bool)$request->input('is_flagged') : null;
        $success = $this->service->toggleFlag($id, $status);

        return response()->json(['success' => $success]);
    }

    /**
     * AJAX: Move email to folder
     */
    public function apiMoveFolder(Request $request, int $id): JsonResponse
    {
        $folder = $request->input('folder', 'trash');
        $success = $this->service->moveFolder($id, $folder);

        return response()->json(['success' => $success]);
    }

    /**
     * AJAX: Assign tags to email
     */
    public function apiSaveTags(Request $request, int $id): JsonResponse
    {
        $tagIds = $request->input('tag_ids', []);
        $success = $this->service->saveEmailTags($id, $tagIds);

        return response()->json(['success' => $success]);
    }

    /**
     * AJAX: Create or update tag definition
     */
    public function apiSaveTag(Request $request): JsonResponse
    {
        $data = $request->validate([
            'id' => 'nullable|integer',
            'tag_name' => 'required|string|max:100',
            'tag_color' => 'required|string|max:50',
            'tag_bg' => 'nullable|string|max:50',
            'icon' => 'nullable|string|max:50',
            'is_notify_alert' => 'nullable|boolean',
            'description' => 'nullable|string|max:255',
        ]);

        $tag = $this->service->saveTag($data, $data['id'] ?? null);

        return response()->json([
            'success' => true,
            'message' => 'Email tag saved successfully.',
            'tag' => $tag,
        ]);
    }

    /**
     * AJAX: Email Data Dashboard & Alert Feed
     */
    public function apiDashboard(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!AuthorizationService::canAccessModule($user, 'webmail')) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        return response()->json([
            'success' => true,
            'dashboard' => $this->service->getEmailDashboard(),
        ]);
    }
}
