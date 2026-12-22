<?php

declare(strict_types=1);

namespace App\Domains\Administration\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class ChunkedBackupUploadService
{
    private const BASE_DIR = 'backup_chunks';

    /**
     * Store a single uploaded binary chunk on the local private disk.
     *
     * @return array{upload_id:string,chunk_index:int,total_chunks:int}
     */
    public function storeChunk(
        string $rawUploadId,
        int $chunkIndex,
        int $totalChunks,
        UploadedFile $chunk,
    ): array {
        $uploadId = $this->sanitizeUploadId($rawUploadId);
        if ($totalChunks < 1 || $totalChunks > 20000) {
            throw new RuntimeException('Invalid total chunk count.');
        }
        if ($chunkIndex < 0 || $chunkIndex >= $totalChunks) {
            throw new RuntimeException('Chunk index out of bounds.');
        }

        if ($chunkIndex === 0) {
            $this->pruneStaleChunkDirectories();
        }

        $dirRel = self::BASE_DIR . '/' . $uploadId;
        Storage::disk('local')->makeDirectory($dirRel);

        $partName = sprintf('part_%06d.bin', $chunkIndex);
        $sourcePath = $chunk->getRealPath();
        if ($sourcePath === false || ! is_file($sourcePath)) {
            throw new RuntimeException("Uploaded chunk #{$chunkIndex} could not be read.");
        }

        $destPath = Storage::disk('local')->path("{$dirRel}/{$partName}");
        if (! @move_uploaded_file($sourcePath, $destPath)) {
            if (! @copy($sourcePath, $destPath)) {
                throw new RuntimeException("Failed to write chunk #{$chunkIndex} to temporary storage.");
            }
        }

        return [
            'upload_id' => $uploadId,
            'chunk_index' => $chunkIndex,
            'total_chunks' => $totalChunks,
        ];
    }

    /**
     * Stream-assemble all uploaded chunks in order into a single archive file and return its full path.
     */
    public function assembleChunks(string $rawUploadId, int $totalChunks, string $originalName = 'snapshot.zip'): string
    {
        @set_time_limit(600);

        $uploadId = $this->sanitizeUploadId($rawUploadId);
        $dirRel = self::BASE_DIR . '/' . $uploadId;
        $dirFull = Storage::disk('local')->path($dirRel);

        if (! is_dir($dirFull)) {
            throw new RuntimeException('Upload session directory not found or expired. Please try uploading again.');
        }

        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $safeExt = in_array($ext, ['zip', 'json'], true) ? $ext : 'zip';
        $assembledFull = "{$dirFull}/assembled.{$safeExt}";

        $out = @fopen($assembledFull, 'wb');
        if ($out === false) {
            throw new RuntimeException('Unable to open temporary file to assemble backup chunks.');
        }

        try {
            for ($i = 0; $i < $totalChunks; $i++) {
                $partPath = sprintf('%s/part_%06d.bin', $dirFull, $i);
                if (! is_file($partPath)) {
                    throw new RuntimeException("Missing upload chunk #{$i} of {$totalChunks}. Please retry the upload.");
                }

                $in = @fopen($partPath, 'rb');
                if ($in === false) {
                    throw new RuntimeException("Unable to read upload chunk #{$i}.");
                }

                stream_copy_to_stream($in, $out);
                fclose($in);
                @unlink($partPath);
            }
        } catch (\Throwable $e) {
            fclose($out);
            @unlink($assembledFull);
            throw $e;
        }

        fclose($out);

        return $assembledFull;
    }

    /**
     * Remove the temporary upload directory and any assembled/partial files.
     */
    public function cleanupUpload(string $rawUploadId): void
    {
        $clean = preg_replace('/[^A-Za-z0-9_-]/', '', trim($rawUploadId)) ?? '';
        if ($clean === '') {
            return;
        }

        $dirRel = self::BASE_DIR . '/' . $clean;
        if (Storage::disk('local')->exists($dirRel)) {
            Storage::disk('local')->deleteDirectory($dirRel);
        }
    }

    /**
     * Delete abandoned partial chunk folders older than 6 hours.
     */
    public function pruneStaleChunkDirectories(): void
    {
        $baseFull = Storage::disk('local')->path(self::BASE_DIR);
        if (! is_dir($baseFull)) {
            return;
        }

        $cutoff = time() - (6 * 3600);
        foreach (File::directories($baseFull) as $dir) {
            if (@filemtime($dir) !== false && @filemtime($dir) < $cutoff) {
                File::deleteDirectory($dir);
            }
        }
    }

    private function sanitizeUploadId(string $rawUploadId): string
    {
        $clean = preg_replace('/[^A-Za-z0-9_-]/', '', trim($rawUploadId)) ?? '';
        if (strlen($clean) < 8 || strlen($clean) > 96) {
            throw new RuntimeException('Invalid chunk upload identifier.');
        }

        return $clean;
    }
}
