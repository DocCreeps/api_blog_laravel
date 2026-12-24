<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Ré-encode l'image avec GD : les métadonnées (EXIF, GPS) ne sont pas recopiées.
 * Un GIF animé devient fixe.
 */
class Image
{
    private const MAX_PIXELS = 25_000_000;

    public static function store(UploadedFile $file, string $directory, int $maxSide): string
    {
        $info = @getimagesize($file->getRealPath());

        if (! $info || $info[0] * $info[1] > self::MAX_PIXELS
            || ! ($source = @imagecreatefromstring(file_get_contents($file->getRealPath())))) {
            throw ValidationException::withMessages(['image' => ['Image illisible ou trop grande.']]);
        }

        // Applique la rotation EXIF avant de la perdre
        if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $angle = match ((int) (@exif_read_data($file->getRealPath())['Orientation'] ?? 1)) {
                3 => 180, 6 => -90, 8 => 90, default => 0,
            };
            if ($angle !== 0) {
                $source = imagerotate($source, $angle, 0);
            }
        }

        $ratio = min(1, $maxSide / max(imagesx($source), imagesy($source)));
        $width = max(1, (int) round(imagesx($source) * $ratio));
        $height = max(1, (int) round(imagesy($source) * $ratio));

        $target = imagecreatetruecolor($width, $height);
        imagealphablending($target, false);
        imagesavealpha($target, true);
        imagecopyresampled($target, $source, 0, 0, 0, 0, $width, $height, imagesx($source), imagesy($source));

        [$extension, $encode] = match ($info[2]) {
            IMAGETYPE_JPEG => ['jpg', fn () => imagejpeg($target, null, 85)],
            IMAGETYPE_WEBP => ['webp', fn () => imagewebp($target, null, 85)],
            IMAGETYPE_GIF => ['gif', fn () => imagegif($target)],
            default => ['png', fn () => imagepng($target)],
        };

        ob_start();
        $encode();
        $path = $directory.'/'.Str::random(40).'.'.$extension;
        Storage::disk('public')->put($path, ob_get_clean());

        return $path;
    }
}
