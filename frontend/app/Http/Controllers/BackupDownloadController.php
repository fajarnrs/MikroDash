<?php

namespace App\Http\Controllers;

use App\Models\StorageBackup;
use App\Services\BackupFileService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BackupDownloadController extends Controller
{
    protected BackupFileService $backupFileService;

    public function __construct(BackupFileService $backupFileService)
    {
        $this->backupFileService = $backupFileService;
    }

    /**
     * Download a backup file
     */
    public function download(Request $request, StorageBackup $storage, string $encodedPath)
    {
        try {
            $relativePath = base64_decode($encodedPath);
            
            if (!$relativePath) {
                abort(400, 'Invalid file path');
            }

            $fileInfo = $this->backupFileService->downloadFile($storage, $relativePath);
            
            return response()->download(
                $fileInfo['path'],
                $fileInfo['name'],
                [
                    'Content-Type' => $fileInfo['mime_type'],
                    'Content-Length' => $fileInfo['size']
                ]
            );
            
        } catch (\Exception $e) {
            abort(404, $e->getMessage());
        }
    }

    /**
     * Preview a backup file content (for text files)
     */
    public function preview(Request $request, StorageBackup $storage, string $encodedPath)
    {
        try {
            $relativePath = base64_decode($encodedPath);
            
            if (!$relativePath) {
                abort(400, 'Invalid file path');
            }

            $fileInfo = $this->backupFileService->downloadFile($storage, $relativePath);
            
            // Only allow preview for text-based files
            $textExtensions = ['txt', 'log', 'rsc', 'export', 'conf', 'cfg'];
            $extension = strtolower(pathinfo($fileInfo['name'], PATHINFO_EXTENSION));
            
            if (!in_array($extension, $textExtensions)) {
                abort(400, 'File type not supported for preview');
            }

            // Limit file size for preview (max 1MB)
            if ($fileInfo['size'] > 1024 * 1024) {
                abort(400, 'File too large for preview');
            }

            $content = file_get_contents($fileInfo['path']);
            
            return response($content, 200, [
                'Content-Type' => 'text/plain; charset=utf-8',
                'Content-Disposition' => 'inline; filename="' . $fileInfo['name'] . '"'
            ]);
            
        } catch (\Exception $e) {
            abort(404, $e->getMessage());
        }
    }

    /**
     * Download file from browse interface
     */
    public function downloadFromBrowse(Request $request, StorageBackup $storage)
    {
        $encodedPath = $request->get('path');
        $relativePath = base64_decode($encodedPath);
        
        if (!$relativePath) {
            abort(400, 'Invalid file path');
        }

        try {
            return $this->backupFileService->downloadFile($storage, $relativePath);
        } catch (\Exception $e) {
            abort(404, $e->getMessage());
        }
    }

    /**
     * Preview file from browse interface
     */
    public function previewFromBrowse(Request $request, StorageBackup $storage)
    {
        $encodedPath = $request->get('path');
        $relativePath = base64_decode($encodedPath);
        
        if (!$relativePath) {
            return response()->json(['error' => 'Invalid file path'], 400);
        }

        try {
            $fullPath = $this->backupFileService->getStoragePath($storage) . '/' . ltrim($relativePath, '/');
            
            if (!file_exists($fullPath)) {
                return response()->json(['error' => 'File not found'], 404);
            }
            
            $mimeType = mime_content_type($fullPath);
            $fileSize = filesize($fullPath);
            
            $isText = str_starts_with($mimeType, 'text/') || in_array($mimeType, [
                'application/json',
                'application/xml',
                'application/javascript'
            ]);
            
            if ($isText && $fileSize < 1024 * 1024) { // Max 1MB for preview
                return response()->json([
                    'content' => file_get_contents($fullPath),
                    'mime_type' => $mimeType,
                    'size' => $fileSize
                ]);
            }
            
            return response()->json([
                'error' => 'File cannot be previewed (too large or binary format)',
                'mime_type' => $mimeType,
                'size' => $fileSize
            ]);
            
        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * Delete file from browse interface
     */
    public function deleteFromBrowse(Request $request, StorageBackup $storage)
    {
        $encodedPath = $request->input('path');
        $relativePath = base64_decode($encodedPath);
        
        if (!$relativePath) {
            return response()->json(['error' => 'Invalid file path'], 400);
        }

        try {
            $fullPath = $this->backupFileService->getStoragePath($storage) . '/' . ltrim($relativePath, '/');
            
            if (!file_exists($fullPath)) {
                return response()->json(['error' => 'File or folder not found'], 404);
            }
            
            if (is_dir($fullPath)) {
                // Delete directory and all its contents
                if (!$this->deleteDirectory($fullPath)) {
                    return response()->json(['error' => 'Failed to delete folder'], 500);
                }
                return response()->json(['success' => true, 'message' => 'Folder deleted successfully']);
            } else {
                // Delete file
                unlink($fullPath);
                return response()->json(['success' => true, 'message' => 'File deleted successfully']);
            }
            
        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * Recursively delete a directory and all its contents
     */
    private function deleteDirectory($dir)
    {
        if (!is_dir($dir)) {
            return false;
        }

        $files = array_diff(scandir($dir), array('.', '..'));
        
        foreach ($files as $file) {
            $filePath = $dir . DIRECTORY_SEPARATOR . $file;
            
            if (is_dir($filePath)) {
                $this->deleteDirectory($filePath);
            } else {
                unlink($filePath);
            }
        }
        
        return rmdir($dir);
    }
}
