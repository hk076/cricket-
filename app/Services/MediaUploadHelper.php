<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * Shared Hardened Image Upload & PHP GD Auto-Crop Square/Compress Helper.
 * Allows PNG, JPEG, WebP ONLY — strictly blocks SVG/PHP/HTML.
 * Automatically center-crops & compresses avatars to crisp 400x400 WebP/JPEG when GD is loaded.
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
     * Auto-crop image from center into a square ($size x $size) and save compressed.
     * Falls back to safe file copy if GD is unavailable.
     */
    public static function optimizeAndCropSquare(string $srcPath, string $destPath, string $mime, int $size = 400, int $quality = 82): bool
    {
        if (!extension_loaded('gd')) {
            return copy($srcPath, $destPath);
        }

        $src = match ($mime) {
            'image/jpeg' => function_exists('imagecreatefromjpeg') ? @imagecreatefromjpeg($srcPath) : false,
            'image/png'  => function_exists('imagecreatefrompng') ? @imagecreatefrompng($srcPath) : false,
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($srcPath) : false,
            default      => false,
        };
        if ($src === false) {
            return false;
        }

        $origW = imagesx($src);
        $origH = imagesy($src);
        if ($origW <= 0 || $origH <= 0) {
            imagedestroy($src);
            return false;
        }

        $side = min($origW, $origH);
        $srcX = (int) floor(($origW - $side) / 2);
        $srcY = (int) floor(($origH - $side) / 2);
        $target = max(64, min(1024, $size));

        $canvas = imagecreatetruecolor($target, $target);
        if ($canvas === false) {
            imagedestroy($src);
            return false;
        }

        if ($mime === 'image/png' || $mime === 'image/webp') {
            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);
            $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
            imagefilledrectangle($canvas, 0, 0, $target, $target, $transparent);
        }

        imagecopyresampled($canvas, $src, 0, 0, $srcX, $srcY, $target, $target, $side, $side);

        $ext = strtolower(pathinfo($destPath, PATHINFO_EXTENSION));
        $ok = match ($ext) {
            'webp'  => function_exists('imagewebp') && @imagewebp($canvas, $destPath, $quality),
            'png'   => function_exists('imagepng') && @imagepng($canvas, $destPath, 6),
            default => function_exists('imagejpeg') && @imagejpeg($canvas, $destPath, $quality),
        };

        imagedestroy($src);
        imagedestroy($canvas);
        return $ok;
    }

    /**
     * Validate and save an uploaded square-cropped image (works for both admin & public forms).
     *
     * @param array<string, mixed> $file
     * @return array{ok: bool, message: string, status_code: int, public_path?: string, size_bytes?: int}
     */
    public static function uploadPublicSquareImage(
        array $file,
        string $subDir,
        string $prefix,
        int $size = 400,
        int $maxBytes = 8388608
    ): array {
        if (!isset($file['error']) || (int) $file['error'] !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'message' => 'Please choose a valid image file to upload.', 'status_code' => 422];
        }

        $origSize = (int) ($file['size'] ?? 0);
        if ($origSize <= 0 || $origSize > $maxBytes) {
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

        if (@getimagesize($tmpPath) === false) {
            return ['ok' => false, 'message' => 'File content is not a valid image.', 'status_code' => 422];
        }

        $safeSubDir = preg_replace('/[^a-z0-9\-]/', '', strtolower($subDir)) ?: 'other';
        $safePrefix = preg_replace('/[^a-z0-9\-]/', '', strtolower($prefix)) ?: 'img';
        $useWebp = extension_loaded('gd') && function_exists('imagewebp');
        $ext = $useWebp ? 'webp' : self::ALLOWED_IMAGE_MIMES[$mime];
        $filename = $safePrefix . '-' . bin2hex(random_bytes(10)) . '.' . $ext;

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

        if (!self::optimizeAndCropSquare($tmpPath, $destPath, $mime, $size, 82)) {
            return ['ok' => false, 'message' => 'Failed to process and save image.', 'status_code' => 500];
        }

        return [
            'ok'          => true,
            'message'     => 'Image uploaded & optimized.',
            'status_code' => 200,
            'public_path' => '/uploads/' . $safeSubDir . '/' . $filename,
            'size_bytes'  => (int) (@filesize($destPath) ?: 0),
        ];
    }

    /**
     * Tenant-scoped upload linked to media_files table (auto-crops player photos & team logos to 400x400).
     *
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
        int $maxBytes = 8388608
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

        if (@getimagesize($tmpPath) === false) {
            return ['ok' => false, 'message' => 'File content is not a valid image.', 'status_code' => 422];
        }

        $safeSubDir = preg_replace('/[^a-z0-9\-]/', '', strtolower($subDir)) ?: 'other';
        $shouldCrop = in_array($purpose, ['player_photo', 'team_logo'], true) && extension_loaded('gd');
        $outMime = $mime;
        $ext = self::ALLOWED_IMAGE_MIMES[$mime];
        if ($shouldCrop && function_exists('imagewebp')) {
            $ext = 'webp';
            $outMime = 'image/webp';
        }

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

        $saved = $shouldCrop
            ? self::optimizeAndCropSquare($tmpPath, $destPath, $mime, 400, 82)
            : move_uploaded_file($tmpPath, $destPath);

        if (!$saved) {
            return ['ok' => false, 'message' => 'Failed to save uploaded image.', 'status_code' => 500];
        }

        $finalSize = (int) (@filesize($destPath) ?: $size);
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
            ':mime'       => $outMime,
            ':size'       => $finalSize,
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
