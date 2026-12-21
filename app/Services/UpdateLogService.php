<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class UpdateLogService
{
    /**
     * Get summary metrics
     */
    public function getKpiSummary(): array
    {
        $total = DB::table('sys_update_logs')->count();
        $bugs = DB::table('sys_update_logs')->where('category', 'like', '%bug%')->count();
        $features = DB::table('sys_update_logs')->where('category', 'like', '%feature%')->count();
        $arch = DB::table('sys_update_logs')->where(function ($q) {
            $q->where('category', 'like', '%arch%')
              ->orWhere('category', 'like', '%security%');
        })->count();
        $uiux = DB::table('sys_update_logs')->where(function ($q) {
            $q->where('category', 'like', '%ui%')
              ->orWhere('category', 'like', '%ux%');
        })->count();

        $latestVersion = DB::table('sys_update_logs')->orderBy('pk_update_id', 'desc')->value('version_tag') ?: 'v1.5.0';

        return [
            'total_prompts' => $total,
            'bug_fixes' => $bugs,
            'features' => $features,
            'architecture' => $arch,
            'ui_ux' => $uiux,
            'latest_version' => $latestVersion,
        ];
    }

    /**
     * Get paginated changelog entries
     */
    public function getLogs(Request $request): LengthAwarePaginator
    {
        $query = DB::table('sys_update_logs')->orderBy('pk_update_id', 'desc');

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                  ->orWhere('summary', 'like', "%{$search}%")
                  ->orWhere('details', 'like', "%{$search}%")
                  ->orWhere('files_modified', 'like', "%{$search}%");
            });
        }

        if ($cat = $request->input('category')) {
            $query->where('category', $cat);
        }

        return $query->paginate($request->input('limit', 20));
    }

    /**
     * Add update log entry
     */
    public function createLog(array $data, ?string $authorName = null): int
    {
        return DB::table('sys_update_logs')->insertGetId([
            'prompt_number' => (int)($data['prompt_number'] ?? (DB::table('sys_update_logs')->max('prompt_number') + 1)),
            'version_tag' => $data['version_tag'] ?? 'v1.5.0',
            'title' => trim($data['title']),
            'category' => $data['category'] ?? 'Feature',
            'summary' => trim($data['summary']),
            'details' => $data['details'] ?? null,
            'files_modified' => is_array($data['files_modified'] ?? null) ? implode(', ', $data['files_modified']) : ($data['files_modified'] ?? null),
            'author_name' => $authorName ?? 'Antigravity AI',
            'logged_at' => now(),
            'created_at' => now(),
        ]);
    }
}
