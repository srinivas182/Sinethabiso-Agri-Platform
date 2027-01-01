<?php

namespace Modules\Farmers;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Draws every picture again: the hidden place and time inside a photo are gone, and it is small for a slow network. */
class Pictures
{
    public function keep(UploadedFile $file, string $folder, int $longest): ?string
    {
        $size = @getimagesize($file->getRealPath());
        // A small file can unpack into a picture that fills the whole memory.
        if ($size === false || $size[0] * $size[1] > 50_000_000) {
            return null;
        }
        $picture = @imagecreatefromstring($file->getContent());
        if (! $picture instanceof GdImage) {
            return null;
        }
        $picture = $this->upright($picture, $file);
        $part = min(1, $longest / max(imagesx($picture), imagesy($picture)));
        $small = imagescale($picture, max(1, (int) (imagesx($picture) * $part)), max(1, (int) (imagesy($picture) * $part)));
        if ($small === false) {
            return null;
        }
        ob_start();
        imagejpeg($small, null, 80);
        $path = "{$folder}/".Str::uuid7().'.jpg';
        Storage::put($path, (string) ob_get_clean());

        return $path;
    }

    private function upright(GdImage $picture, UploadedFile $file): GdImage
    {
        $turn = match ((@exif_read_data($file->getRealPath()) ?: [])['Orientation'] ?? 1) {
            3 => 180, 6 => -90, 8 => 90, default => 0
        };

        return $turn === 0 ? $picture : (imagerotate($picture, $turn, 0) ?: $picture);
    }
}
