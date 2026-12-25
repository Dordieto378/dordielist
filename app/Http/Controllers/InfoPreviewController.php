<?php

namespace App\Http\Controllers;

use App\Support\InfoPreview;
use Illuminate\Http\Request;

class InfoPreviewController extends Controller
{
    public function __invoke(Request $request, int $width)
    {
        $preview = InfoPreview::forPath($request->query('path'));
        abort_unless($preview && $request->query('v') === $preview->version, 404);

        $image = $preview->render($width);
        if ($image === null) {
            return redirect()->to($preview->originalUrl());
        }

        [$bytes, $mime] = $image;

        return response($bytes, 200, [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, max-age=604800',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
