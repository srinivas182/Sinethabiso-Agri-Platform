<?php

namespace Modules\Approvals;

use App\Platform\Field\YesParts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** The photo of a receipt for the phone of a manager. It comes as text, so that it never lies on the phone as a loose file. */
class PhotoController
{
    public function __invoke(Request $request, string $kind, string $id, YesParts $parts): JsonResponse
    {
        $path = $parts->find($kind)?->photo($request->user(), $id);
        $file = $path === null ? null : Storage::get($path);
        $picture = $file === null ? false : @imagecreatefromstring($file);
        abort_if($picture === false, 404);
        $small = imagesx($picture) > 800 ? imagescale($picture, 800) : $picture;
        abort_if($small === false, 404);
        ob_start();
        imagejpeg($small, null, 65);

        return response()->json(['image' => base64_encode((string) ob_get_clean())]);
    }
}
