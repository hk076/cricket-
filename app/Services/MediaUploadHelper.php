<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use PDO;

/**
 * Shared Hardened Image Upload Helper (PNG, JPEG, WebP ONLY — blocks SVG/PHP/HTML).
 * Confines paths with realpath() inside public/uploads/{subDir}.
 */
final class MediaUploadHelper
{
    public const ALLOWED_IMAGE_MIMES = [
        'image/png'  => 'png',
        'image/jpeg' => 'jpg',
        'image/webp' => 'webp',
    ];

    /**
     * @param array<string, mixed> $file
     * @return array{ok: bool, message: string, status_code: int, media_id?: int, public_path?: string}
     */
    public static function uploadImage(
        int $organizationId,
        int $actorUserId,
        array $file,
        string $subDir,
        string $purpose,
        string $prefix,
        int $maxBytes = 2097152
    ): array {
        if (!isset($file['error']) || (int) $file['error'] !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'message' => 'Please choose a valid image file to upload.', 'status_code' => 422];
        }

        $size = (int) ($file['size'] ?? 0);
        if ($size <= 0 || $size > $maxBytes) {
            $limitMb = max(1, (int) round($maxBytes / (1024 * 1024)));
            return ['ok' => false, 'message' => "Image must be smaller than {$limitMb} MB.", 'status_code' => 422];
        }

        $tmpPath = (string) ($file['tmp_name'] ?? '');
        if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
            return ['ok' => false, 'message' => 'Invalid uploaded file.', 'status_code' => 422];
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo !== false ? (string) finfo_file($finfo, $tmpPath) : '';
        if ($finfo !== false) {
            finfo_close($finfo);
        }
        if (!array_key_exists($mime, self::ALLOWED_IMAGE_MIMES)) {
            return ['ok' => false, 'message' => 'Only PNG, JPEG, and WebP images are allowed. SVG files are blocked for security.', 'status_code' => 422];
        }

        $imgInfo = @getimagesize($tmpPath);
        if ($imgInfo === false) {
            return ['ok' => false, 'message' => 'File content is not a valid image.', 'status_code' => 422];
        }

        $safeSubDir = preg_replace('/[^a-z0-9\-]/', '', strtolower($subDir)) ?: 'other';
        $ext = self::ALLOWED_IMAGE_MIMES[$mime];
        $filename = $prefix . '-' . $organizationId . '-' . bin2hex(random_bytes(12)) . '.' . $ext;
        $targetDir = base_path('public/uploads/' . $safeSubDir);
        if (!is_dir($targetDir)) {
            @mkdir($targetDir, 0750, true);
        }
        $realDir = realpath($targetDir);
        if ($realDir === false) {
            return ['ok' => false, 'message' => 'Upload directory is not accessible.', 'status_code' => 500];
        }

        $destPath = $realDir . DIRECTORY_SEPARATOR . $filename;
        if (!str_starts_with($destPath, $realDir . DIRECTORY_SEPARATOR)) {
            return ['ok' => false, 'message' => 'Invalid upload path.', 'status_code' => 400];
        }

        if (!move_uploaded_file($tmpPath, $destPath)) {
            return ['ok' => false, 'message' => 'Failed to save uploaded image.', 'status_code' => 500];
        }

        $publicPath = '/uploads/' . $safeSubDir . '/' . $filename;
        $checksum = hash_file('sha256', $destPath) ?: null;
        $origName = mb_substr(basename((string) ($file['name'] ?? $filename)), 0, 255);
        $now = utc_now();

        $stmt = Database::connection()->prepare(
            'INSERT INTO media_files (uuid, organization_id, uploaded_by_user_id, purpose, storage_disk, storage_path, original_filename, mime_type, file_size_bytes, sha256_checksum, visibility, created_at, updated_at)
             VALUES (:uuid, :org_id, :user_id, :purpose, \'local\', :path, :orig, :mime, :size, :checksum, \'public\', :created_at, :updated_at)'
        );
        $stmt->execute([
            ':uuid'       => AuthService::generateUuidV4(),
            ':org_id'     => $organizationId,
            ':user_id'    => $actorUserId,
            ':purpose'    => $purpose,
            ':path'       => $publicPath,
            ':orig'       => $origName,
            ':mime'       => $mime,
            ':size'       => $size,
            ':checksum'   => $checksum,
            ':created_at' => $now,
            ':updated_at' => $now,
        ]);

        return [
            'ok'          => true,
            'message'     => 'Image uploaded successfully.',
            'status_code' => 200,
            'media_id'    => (int) Database::connection()->lastInsertId(),
            'public_path' => $publicPath,
        ];
    }
}
