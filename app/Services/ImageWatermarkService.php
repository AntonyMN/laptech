<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Storage;

class ImageWatermarkService
{
    public function isEnabled(): bool
    {
        return filter_var(Setting::get('watermark_enabled', false), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Stamp a subtle corner ownership badge onto a stored public URL (/images/... or /storage/...).
     */
    public function applyToPublicUrl(?string $publicUrl, string $label = 'laptech.co.ke'): bool
    {
        if (! $publicUrl || str_starts_with($publicUrl, 'http')) {
            return false;
        }

        if (str_starts_with($publicUrl, '/storage/')) {
            $rel = substr($publicUrl, strlen('/storage/'));
            return $this->applyToPublicDiskPath($rel, $label);
        }

        $path = public_path(ltrim($publicUrl, '/'));
        return $this->applyToFile($path, $label);
    }

    /**
     * Stamp a subtle watermark onto a file stored on Laravel's public disk.
     */
    public function applyToPublicDiskPath(string $relativePath, string $label = 'laptech.co.ke'): bool
    {
        if (! $this->isEnabled() || ! extension_loaded('gd')) {
            return false;
        }

        if (! Storage::disk('public')->exists($relativePath)) {
            return false;
        }

        $raw = Storage::disk('public')->get($relativePath);
        $ext = strtolower(pathinfo($relativePath, PATHINFO_EXTENSION) ?: 'jpg');
        $stamped = $this->renderWatermarkBytes($raw, $ext, $label);

        if (! $stamped) {
            return false;
        }

        Storage::disk('public')->put($relativePath, $stamped);
        return true;
    }

    /**
     * Stamp a subtle watermark directly onto an absolute local image file path.
     */
    public function applyToFile(string $absolutePath, string $label = 'laptech.co.ke'): bool
    {
        if (! $this->isEnabled() || ! extension_loaded('gd') || ! is_file($absolutePath)) {
            return false;
        }

        $raw = @file_get_contents($absolutePath);
        if (! is_string($raw) || $raw === '') {
            return false;
        }

        $ext = strtolower(pathinfo($absolutePath, PATHINFO_EXTENSION) ?: 'jpg');
        $stamped = $this->renderWatermarkBytes($raw, $ext, $label);

        if (! $stamped) {
            return false;
        }

        return @file_put_contents($absolutePath, $stamped) !== false;
    }

    /**
     * Render a crisp bottom-right semi-transparent badge on valid JPEG/PNG/WebP bytes.
     */
    protected function renderWatermarkBytes(string $rawBytes, string $ext, string $label): ?string
    {
        $img = @imagecreatefromstring($rawBytes);
        if (! $img) {
            return null;
        }

        $width = imagesx($img);
        $height = imagesy($img);

        // Skip tiny thumbnails / icons to avoid visual clutter
        if ($width < 180 || $height < 140) {
            imagedestroy($img);
            return null;
        }

        imagealphablending($img, true);
        imagesavealpha($img, true);

        $font = 4;
        $textWidth = imagefontwidth($font) * strlen($label);
        $textHeight = imagefontheight($font);

        $padX = 10;
        $padY = 6;
        $margin = max(10, (int) round($width * 0.02));

        $boxW = $textWidth + ($padX * 2);
        $boxH = $textHeight + ($padY * 2);
        $x1 = max(4, $width - $boxW - $margin);
        $y1 = max(4, $height - $boxH - $margin);
        $x2 = min($width - 2, $x1 + $boxW);
        $y2 = min($height - 2, $y1 + $boxH);

        // Translucent dark slate pill + crisp off-white text
        $bgColor = imagecolorallocatealpha($img, 18, 18, 22, 48);
        $textColor = imagecolorallocatealpha($img, 255, 255, 255, 16);

        imagefilledrectangle($img, $x1, $y1, $x2, $y2, $bgColor);
        imagestring($img, $font, $x1 + $padX, $y1 + $padY, $label, $textColor);

        ob_start();
        $ok = match ($ext) {
            'png' => imagepng($img, null, 6),
            'webp' => function_exists('imagewebp') ? imagewebp($img, null, 88) : imagejpeg($img, null, 90),
            default => imagejpeg($img, null, 90),
        };
        $output = ob_get_clean();
        imagedestroy($img);

        return ($ok && is_string($output) && $output !== '') ? $output : null;
    }
}
