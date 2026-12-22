<?php

declare(strict_types=1);

namespace App\Http\Controllers\Administration;

use App\Domains\Administration\Services\ChunkedBackupUploadService;
use App\Domains\Administration\Services\ScopeAuthorizationService;
use App\Domains\Administration\Services\SystemBackupService;
use App\Domains\Administration\Services\SystemSettingsService;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class BackupController extends Controller
{
    public function __construct(
        private readonly ScopeAuthorizationService $scopeService,
        private readonly SystemSettingsService $settingsService,
        private readonly SystemBackupService $backupService,
        private readonly ChunkedBackupUploadService $chunkUploadService,
    ) {}

    public function store(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $validated = $request->validate([
            'backup_label' => ['nullable', 'string', 'max:150'],
        ]);

        try {
            $meta = $this->backupService->createSnapshot((string) ($validated['backup_label'] ?? ''), $user->id);

            return redirect()->back()->with(
                'success',
                "Full backup '{$meta['label']}' created ({$meta['tables']} tables, {$meta['rows']} rows, {$meta['files']} file(s)) and SHA-256 verified."
            );
        } catch (Throwable $e) {
            return redirect()->back()->with('error', "Backup failed: {$e->getMessage()}");
        }
    }

    public function restore(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        try {
            $res = $this->backupService->restoreFromStoredUuid($uuid, true);

            return redirect()->back()->with(
                'success',
                "Snapshot restored cleanly ({$res['tables_restored']} tables, {$res['rows_restored']} rows, {$res['attachments_restored']} file(s))."
            );
        } catch (Throwable $e) {
            return redirect()->back()->with('error', "Restore failed: {$e->getMessage()}");
        }
    }

    public function uploadChunk(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $validated = $request->validate([
            'upload_id' => ['required', 'string', 'min:8', 'max:96'],
            'chunk_index' => ['required', 'integer', 'min:0'],
            'total_chunks' => ['required', 'integer', 'min:1', 'max:20000'],
            'original_name' => ['nullable', 'string', 'max:255'],
            'chunk' => ['required', 'file', 'max:20480'],
        ]);

        /** @var UploadedFile $chunkFile */
        $chunkFile = $validated['chunk'];

        try {
            $meta = $this->chunkUploadService->storeChunk(
                rawUploadId: (string) $validated['upload_id'],
                chunkIndex: (int) $validated['chunk_index'],
                totalChunks: (int) $validated['total_chunks'],
                chunk: $chunkFile,
            );

            return response()->json([
                'ok' => true,
                'upload_id' => $meta['upload_id'],
                'chunk_index' => $meta['chunk_index'],
                'received' => $meta['chunk_index'] + 1,
                'total_chunks' => $meta['total_chunks'],
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function finalizeChunkedRestore(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $validated = $request->validate([
            'upload_id' => ['required', 'string', 'min:8', 'max:96'],
            'total_chunks' => ['required', 'integer', 'min:1', 'max:20000'],
            'original_name' => ['nullable', 'string', 'max:255'],
            'restore_attachments' => ['nullable', 'boolean'],
        ]);

        $uploadId = (string) $validated['upload_id'];

        try {
            $assembledPath = $this->chunkUploadService->assembleChunks(
                rawUploadId: $uploadId,
                totalChunks: (int) $validated['total_chunks'],
                originalName: (string) ($validated['original_name'] ?? 'snapshot.zip'),
            );

            $raw = $this->backupService->extractJsonFromFile($assembledPath);
            $res = $this->backupService->restoreFromRawJson(
                $raw,
                (bool) ($validated['restore_attachments'] ?? true)
            );

            return redirect()->back()->with(
                'success',
                "Uploaded archive restored cleanly ({$res['tables_restored']} tables, {$res['rows_restored']} rows, {$res['attachments_restored']} file(s))."
            );
        } catch (Throwable $e) {
            return redirect()->back()->with('error', "Upload restore failed: {$e->getMessage()}");
        } finally {
            $this->chunkUploadService->cleanupUpload($uploadId);
        }
    }

    public function uploadRestore(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $validated = $request->validate([
            'backup_file' => ['required', 'file', 'max:2097152'],
            'restore_attachments' => ['nullable', 'boolean'],
        ]);

        /** @var UploadedFile $file */
        $file = $validated['backup_file'];

        try {
            $raw = $this->backupService->extractJsonFromFile($file->getRealPath());
            $res = $this->backupService->restoreFromRawJson($raw, (bool) ($validated['restore_attachments'] ?? true));

            return redirect()->back()->with(
                'success',
                "Uploaded archive restored cleanly ({$res['tables_restored']} tables, {$res['rows_restored']} rows, {$res['attachments_restored']} file(s))."
            );
        } catch (Throwable $e) {
            return redirect()->back()->with('error', "Upload restore failed: {$e->getMessage()}");
        }
    }

    public function updateSchedule(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $validated = $request->validate([
            'backup_frequency' => ['required', 'in:hourly,daily,weekly'],
            'backup_hour' => ['required', 'string', 'max:10'],
            'backup_retention_days' => ['required', 'integer', 'min:1', 'max:3650'],
        ]);

        $this->settingsService->upsertMany('backup', $validated);
        $pruned = $this->backupService->pruneExpiredSnapshots();

        $pruneNote = $pruned > 0 ? " ({$pruned} expired archive(s) pruned)" : '';

        return redirect()->back()->with('success', "Automated backup schedule and retention policy saved{$pruneNote}.");
    }

    public function download(Request $request, string $uuid): BinaryFileResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        $snap = DB::table('system_backup_snapshots')->where('uuid', $uuid)->first();
        abort_if($snap === null, 404);

        $relPath = $this->backupService->resolveArchivePath($uuid);
        abort_if($relPath === null, 404);

        $path = Storage::disk('local')->path($relPath);
        $ext = pathinfo($relPath, PATHINFO_EXTENSION) ?: 'zip';
        $filename = (preg_replace('/[^A-Za-z0-9._-]+/', '_', (string) $snap->backup_label) ?: 'hrms_backup') . '.' . $ext;

        return response()->download($path, $filename);
    }

    public function destroy(Request $request, string $uuid): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->scopeService->authorizePermission($user, 'audit.view');

        Storage::disk('local')->delete(["backups/{$uuid}.zip", "backups/{$uuid}.json"]);
        DB::table('system_backup_snapshots')->where('uuid', $uuid)->delete();

        return redirect()->back()->with('success', 'Backup archive deleted from storage and database.');
    }
}
