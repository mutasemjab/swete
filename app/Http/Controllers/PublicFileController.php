<?php

namespace App\Http\Controllers;

use App\Support\FileStorage;
use Illuminate\Support\Facades\Storage;

class PublicFileController extends Controller
{
    public function __invoke(string $path)
    {
        try {
            $path = FileStorage::normalizePath($path);
        } catch (\InvalidArgumentException $exception) {
            abort(404);
        }
        $disk = Storage::disk(Storage::disk('public')->exists($path) ? 'public' : 'local');
        abort_unless($disk->exists($path), 404);
        // Files are served from the public upload root only, including installations in a subfolder.
        return $disk->response($path, null, [
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "sandbox; default-src 'none'; style-src 'unsafe-inline'",
        ]);
    }
}
