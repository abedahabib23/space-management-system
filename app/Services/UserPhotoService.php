<?php

namespace App\Services;

use App\Models\User;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Staff profile photos on the `public` disk. Each upload is decoded and re-encoded with GD,
 * so hidden metadata (EXIF GPS location, device, time; PNG text chunks) is never stored or
 * served; a phone photo's EXIF orientation is applied first so it isn't saved sideways.
 * Files get a random name, never the uploaded one. The old file is deleted only after the
 * new path is saved, so a failed save never leaves a user pointing at a missing file.
 */
class UserPhotoService
{
    public const DISK = 'public';

    public const DIRECTORY = 'users/photos';

    private const JPEG_QUALITY = 85;

    private const WEBP_QUALITY = 85;

    public function replace(User $user, UploadedFile $photo): void
    {
        [$bytes, $extension] = $this->withoutMetadata($photo);

        $path = self::DIRECTORY.'/'.Str::random(40).'.'.$extension;
        Storage::disk(self::DISK)->put($path, $bytes);

        $old = $user->photo_path;
        $user->forceFill(['photo_path' => $path])->save();

        $this->deleteFile($old);
    }

    public function remove(User $user): void
    {
        $old = $user->photo_path;

        if ($old === null) {
            return;
        }

        $user->forceFill(['photo_path' => null])->save();

        $this->deleteFile($old);
    }

    /**
     * The image re-encoded in its own format (JPEG, PNG or WebP — what the request allows),
     * with only the pixels kept.
     *
     * @return array{0: string, 1: string} the encoded bytes and the file extension
     */
    private function withoutMetadata(UploadedFile $photo): array
    {
        $source = $photo->getRealPath();
        $type = @getimagesize($source)[2] ?? null;
        $image = @imagecreatefromstring((string) file_get_contents($source));

        if (! $image instanceof GdImage || ! in_array($type, [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            throw ValidationException::withMessages([
                'photo' => __('This image could not be read. Try another JPG, PNG or WebP file.'),
            ]);
        }

        if ($type === IMAGETYPE_JPEG) {
            $image = $this->upright($image, $source);
        }

        ob_start();

        try {
            match ($type) {
                IMAGETYPE_JPEG => imagejpeg($image, null, self::JPEG_QUALITY),
                IMAGETYPE_PNG => $this->encodePng($image),
                IMAGETYPE_WEBP => $this->encodeWebp($image),
            };

            $bytes = (string) ob_get_contents();
        } finally {
            ob_end_clean();
            imagedestroy($image);
        }

        return [$bytes, match ($type) {
            IMAGETYPE_JPEG => 'jpg',
            IMAGETYPE_PNG => 'png',
            IMAGETYPE_WEBP => 'webp',
        }];
    }

    /**
     * Applies the EXIF orientation of a JPEG (phones store the photo sideways and set a tag),
     * because the tag itself is dropped with the rest of the metadata.
     */
    private function upright(GdImage $image, string $source): GdImage
    {
        $orientation = function_exists('exif_read_data') ? (@exif_read_data($source)['Orientation'] ?? 1) : 1;

        $rotated = match ((int) $orientation) {
            3, 4 => imagerotate($image, 180, 0),
            5, 6 => imagerotate($image, -90, 0),
            7, 8 => imagerotate($image, 90, 0),
            default => $image,
        };

        if ($rotated instanceof GdImage && in_array((int) $orientation, [2, 4, 5, 7], true)) {
            imageflip($rotated, IMG_FLIP_HORIZONTAL);
        }

        return $rotated instanceof GdImage ? $rotated : $image;
    }

    private function encodePng(GdImage $image): void
    {
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagepng($image);
    }

    private function encodeWebp(GdImage $image): void
    {
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagewebp($image, null, self::WEBP_QUALITY);
    }

    private function deleteFile(?string $path): void
    {
        if ($path !== null && str_starts_with($path, self::DIRECTORY.'/')) {
            Storage::disk(self::DISK)->delete($path);
        }
    }
}
