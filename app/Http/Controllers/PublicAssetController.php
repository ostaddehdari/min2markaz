<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PublicAssetController extends Controller
{
    private const MIME_TYPES = [
        'css' => 'text/css; charset=UTF-8',
        'js' => 'application/javascript; charset=UTF-8',
        'map' => 'application/json; charset=UTF-8',
        'svg' => 'image/svg+xml',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
        'ico' => 'image/x-icon',
        'woff' => 'font/woff',
        'woff2' => 'font/woff2',
        'ttf' => 'font/ttf',
        'eot' => 'application/vnd.ms-fontobject',
    ];

    public function show(string $assetPath): BinaryFileResponse
    {
        abort_unless((bool) preg_match('#\A(?:assets|css|js)/[A-Za-z0-9._/-]+\z#', $assetPath), 404);

        return $this->serve(public_path(), $assetPath);
    }

    // Compatibility for previously cached pages. Never expose Composer's vendor directory.
    public function daypilot(): BinaryFileResponse
    {
        return $this->serve(public_path(), 'assets/vendors/daypilot/daypilot-javascript.min.js');
    }

    public function storage(string $assetPath): BinaryFileResponse
    {
        abort_unless((bool) preg_match('#\A[A-Za-z0-9._/-]+\z#', $assetPath), 404);

        return $this->serve(Storage::disk('public')->path(''), $assetPath);
    }

    public function favicon(): BinaryFileResponse
    {
        return $this->serve(public_path(), 'assets/media/app/favicon.ico');
    }

    private function serve(string $root, string $relative): BinaryFileResponse
    {
        abort_if(str_contains($relative, '..') || str_contains($relative, '\\') || str_contains($relative, "\0"), 404);
        $realRoot = realpath($root);
        $file = $realRoot === false ? false : realpath($realRoot.'/'.$relative);
        abort_unless(
            $file !== false
            && is_file($file)
            && str_starts_with($file, rtrim($realRoot, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR),
            404,
        );
        $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        abort_unless(isset(self::MIME_TYPES[$extension]), 404);

        return response()->file($file, [
            'Content-Type' => self::MIME_TYPES[$extension],
            'Cache-Control' => 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
