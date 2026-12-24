<?php

namespace App\Http\Controllers;

use App\Helpers\MediaStorage;
use Illuminate\Http\Request;

/**
 * Streams a private document (identity card, licence, address proof, prescription).
 *
 * Reached only through a signed, short-lived link (route `private.document`, `signed` middleware) that an authorised
 * API answer gave out. Nothing here can be reached by guessing a file name: the files are outside the web root.
 */
class PrivateDocumentController extends Controller
{
    /** Types the browser may show inline. Anything else is sent as a download, so an uploaded .html / .svg can never run on our origin. */
    private const INLINE = [
        'pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png',
        'gif' => 'image/gif', 'webp' => 'image/webp',
    ];

    public function show(Request $request, string $file)
    {
        // "<token>.<ext>": the token is the encoded path, the extension is only there for the browser / panels.
        $path = MediaStorage::privatePathFromToken((string) pathinfo($file, PATHINFO_FILENAME));
        if (!$path || !MediaStorage::privateDisk()->exists($path)) {
            abort(404);
        }

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $inline = self::INLINE[$extension] ?? null;

        return MediaStorage::privateDisk()->response($path, 'document.' . $extension, [
            'Content-Type' => $inline ?? 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Referrer-Policy' => 'no-referrer',
        ], $inline ? 'inline' : 'attachment');
    }
}
