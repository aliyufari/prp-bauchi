<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Storage;

/**
 * Serves profile pictures straight from the "public" disk.
 *
 * Pictures used to be linked as /storage/avatars/..., which only works while public/storage is a
 * live link to storage/app/public. On copied folders (Windows zips) and on the Docker public
 * volume that link is a stale copy, so a newly uploaded picture never showed. This route
 * does not depend on the link.
 */
class AvatarController extends Controller
{
    public function __invoke(string $file)
    {
        $path = "avatars/{$file}";
        abort_unless(Storage::disk('public')->exists($path), 404);

        // File names are unique per upload, so a long cache is safe.
        return Storage::disk('public')->response($path, null, ['Cache-Control' => 'private, max-age=604800']);
    }
}
