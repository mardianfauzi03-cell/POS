<?php
/**
 * Product Photo Upload, Resize & WEBP Compression Helper
 * - Validates MIME type, extension, and upload size on server.
 * - Resizes and centers into a 1:1 square 500x500px canvas (preserving aspect ratio).
 * - Compresses to WEBP (target ~50-150 KB) with JPEG fallback.
 * - Stores relative path (uploads/products/...) — never Base64 in DB.
 */

if (!function_exists('ensureProductPhotoColumn')) {
    function ensureProductPhotoColumn($conn) {
        static $checked = null;
        if ($checked !== null) return $checked;
        try {
            $res = $conn->query("SHOW COLUMNS FROM produk LIKE 'foto'");
            if ($res && $res->num_rows > 0) {
                $checked = true;
                return true;
            }
            $checked = (bool)$conn->query("ALTER TABLE produk ADD COLUMN foto VARCHAR(255) NULL DEFAULT NULL AFTER nama");
            return $checked;
        } catch (Throwable $e) {
            error_log('ensureProductPhotoColumn error: ' . $e->getMessage());
            $checked = false;
            return false;
        }
    }
}

if (!function_exists('processAndSaveProductPhoto')) {
    function processAndSaveProductPhoto($file, $maxDim = 500, $targetMaxBytes = 153600) {
        if (!is_array($file) || !isset($file['error']) || (int)$file['error'] === UPLOAD_ERR_NO_FILE) {
            return ['ok' => false, 'skipped' => true, 'message' => 'Tidak ada file diunggah'];
        }
        if ((int)$file['error'] !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'skipped' => false, 'message' => 'Upload file gagal (kode ' . (int)$file['error'] . ')'];
        }

        $tmpPath = (string)($file['tmp_name'] ?? '');
        if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
            if (!file_exists($tmpPath)) {
                return ['ok' => false, 'skipped' => false, 'message' => 'File sementara tidak ditemukan'];
            }
        }

        $rawSize = (int)($file['size'] ?? filesize($tmpPath));
        if ($rawSize <= 0 || $rawSize > 10 * 1024 * 1024) {
            return ['ok' => false, 'skipped' => false, 'message' => 'Ukuran foto maksimal 10 MB'];
        }

        $origName = (string)($file['name'] ?? '');
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        $allowedExts = ['jpg', 'jpeg', 'png', 'webp'];
        if (!in_array($ext, $allowedExts, true)) {
            return ['ok' => false, 'skipped' => false, 'message' => 'Format foto harus JPG, JPEG, PNG, atau WEBP'];
        }

        $mime = '';
        if (function_exists('finfo_open')) {
            $finfo = @finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo) {
                $mime = (string)@finfo_file($finfo, $tmpPath);
                @finfo_close($finfo);
            }
        }
        if ($mime === '' && function_exists('getimagesize')) {
            $info = @getimagesize($tmpPath);
            $mime = (string)($info['mime'] ?? '');
        }

        $allowedMimes = ['image/jpeg', 'image/pjpeg', 'image/png', 'image/webp'];
        if (!in_array(strtolower($mime), $allowedMimes, true)) {
            return ['ok' => false, 'skipped' => false, 'message' => 'Tipe MIME gambar tidak valid (' . $mime . ')'];
        }

        if (!extension_loaded('gd')) {
            return ['ok' => false, 'skipped' => false, 'message' => 'Ekstensi PHP GD belum aktif untuk memproses gambar'];
        }

        $srcImg = null;
        if (strpos($mime, 'jpeg') !== false) {
            $srcImg = @imagecreatefromjpeg($tmpPath);
            if ($srcImg && function_exists('exif_read_data')) {
                $exif = @exif_read_data($tmpPath);
                $ort = (int)($exif['Orientation'] ?? 1);
                if ($ort === 3) $srcImg = imagerotate($srcImg, 180, 0);
                elseif ($ort === 6) $srcImg = imagerotate($srcImg, -90, 0);
                elseif ($ort === 8) $srcImg = imagerotate($srcImg, 90, 0);
            }
        } elseif ($mime === 'image/png') {
            $srcImg = @imagecreatefrompng($tmpPath);
        } elseif ($mime === 'image/webp' && function_exists('imagecreatefromwebp')) {
            $srcImg = @imagecreatefromwebp($tmpPath);
        }

        if (!$srcImg) {
            return ['ok' => false, 'skipped' => false, 'message' => 'File gambar tidak dapat dibaca atau rusak'];
        }

        $origW = imagesx($srcImg);
        $origH = imagesy($srcImg);
        if ($origW <= 0 || $origH <= 0) {
            imagedestroy($srcImg);
            return ['ok' => false, 'skipped' => false, 'message' => 'Dimensi gambar tidak valid'];
        }

        $targetSize = max(1, (int)$maxDim);
        $scale = $targetSize / max($origW, $origH);
        $drawW = max(1, (int)round($origW * $scale));
        $drawH = max(1, (int)round($origH * $scale));
        $dstX = (int)floor(($targetSize - $drawW) / 2);
        $dstY = (int)floor(($targetSize - $drawH) / 2);

        $newW = $targetSize;
        $newH = $targetSize;
        $dstImg = imagecreatetruecolor($newW, $newH);
        $useWebp = function_exists('imagewebp');

        if ($useWebp) {
            imagealphablending($dstImg, false);
            imagesavealpha($dstImg, true);
            $transparent = imagecolorallocatealpha($dstImg, 255, 255, 255, 127);
            imagefilledrectangle($dstImg, 0, 0, $newW, $newH, $transparent);
            imagealphablending($dstImg, true);
        } else {
            $white = imagecolorallocate($dstImg, 255, 255, 255);
            imagefilledrectangle($dstImg, 0, 0, $newW, $newH, $white);
        }

        imagecopyresampled($dstImg, $srcImg, $dstX, $dstY, 0, 0, $drawW, $drawH, $origW, $origH);
        imagedestroy($srcImg);

        $rootDir = dirname(__DIR__);
        $relDir = function_exists('getTenantUploadRelDir') ? getTenantUploadRelDir('products') : 'uploads/products';
        $absDir = $rootDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relDir);
        if (!is_dir($absDir)) {
            @mkdir($absDir, 0755, true);
        }
        if (!is_dir($absDir) || !is_writable($absDir)) {
            imagedestroy($dstImg);
            return ['ok' => false, 'skipped' => false, 'message' => 'Folder penyimpanan ' . $relDir . ' tidak dapat ditulis'];
        }

        $fileExt = $useWebp ? 'webp' : 'jpg';
        $fileName = 'prod_' . date('Ymd_His') . '_' . bin2hex(random_bytes(5)) . '.' . $fileExt;
        $absPath = $absDir . DIRECTORY_SEPARATOR . $fileName;
        $relPath = $relDir . '/' . $fileName;

        $saved = false;
        foreach ([82, 74, 65, 56, 48] as $q) {
            if ($useWebp) {
                $ok = @imagewebp($dstImg, $absPath, $q);
            } else {
                $ok = @imagejpeg($dstImg, $absPath, $q);
            }
            if ($ok && file_exists($absPath)) {
                $saved = true;
                if (filesize($absPath) <= $targetMaxBytes) {
                    break;
                }
            }
        }

        imagedestroy($dstImg);

        if (!$saved || !file_exists($absPath)) {
            return ['ok' => false, 'skipped' => false, 'message' => 'Gagal menyimpan file gambar terkompresi'];
        }

        return [
            'ok' => true,
            'skipped' => false,
            'path' => $relPath,
            'size_bytes' => filesize($absPath),
            'width' => $newW,
            'height' => $newH,
            'format' => $fileExt
        ];
    }
}

if (!function_exists('safeDeleteProductPhotoIfUnused')) {
    function safeDeleteProductPhotoIfUnused($conn, $photoPath, $excludeProductId = 0) {
        $rel = ltrim(str_replace('\\', '/', trim((string)$photoPath)), '/');
        $tid = function_exists('getCurrentTenantId') ? max(1, getCurrentTenantId()) : 1;
        $tenantPrefix = 'uploads/tenants/' . $tid . '/products/';
        $isTenantPath = strpos($rel, $tenantPrefix) === 0;
        $isLegacyPath = ($tid === 1 && strpos($rel, 'uploads/products/') === 0);
        if ($rel === '' || (!$isTenantPath && !$isLegacyPath) || strpos($rel, '..') !== false) {
            return false;
        }
        $stmt = $conn->prepare("SELECT COUNT(*) AS cnt FROM produk WHERE foto = ? AND id != ? AND tenant_id = ?");
        if ($stmt) {
            $exId = (int)$excludeProductId;
            $stmt->bind_param('sii', $rel, $exId, $tid);
            $stmt->execute();
            $cnt = (int)($stmt->get_result()->fetch_assoc()['cnt'] ?? 0);
            $stmt->close();
            if ($cnt > 0) {
                return false;
            }
        }
        $abs = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
        if (is_file($abs)) {
            return @unlink($abs);
        }
        return false;
    }
}
