<?php

namespace App\Http\Middleware;

use App\Helpers\CommonHelper;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

/**
 * Rejects any request carrying an uploaded file whose name ends in a server-side script or
 * browser-executable extension. Uploads are stored under their client extension in the public
 * disk (served from /storage) - or under the extension guessed from their content (store()/putFile()) -
 * and several upload endpoints have no file-type rule, so a file like `x.php` or `x.html` would
 * otherwise be executed / rendered from this domain.
 * No legitimate upload in the panel, apps or website uses these extensions.
 */
class BlockScriptUploads
{
    /** An SVG larger than this is refused rather than scanned (a logo or icon is a few kilobytes). */
    private const SVG_MAX_BYTES = 5 * 1024 * 1024;

    private const BLOCKED = [
        'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'pht', 'phtml', 'phar', 'phps', 'cgi',
        'htaccess', 'html', 'htm', 'xhtml', 'shtml', 'xht', 'js', 'mjs', 'hta', 'swf',
        'svgz', 'xsl', 'xslt',
    ];

    public function handle(Request $request, Closure $next)
    {
        foreach ($this->files($request->allFiles()) as $file) {
            $name = strtolower(trim((string) $file->getClientOriginalName()));
            $ext = strtolower(trim((string) $file->getClientOriginalExtension()));
            // store()/putFile() name the file by its content type, so check that extension as well.
            $guessed = $file->isValid() ? strtolower((string) $file->guessExtension()) : '';
            if (in_array($ext, self::BLOCKED, true) || in_array($guessed, self::BLOCKED, true) || str_starts_with($name, '.')) {
                return CommonHelper::responseError('invalid_file_type');
            }
            // An SVG is a document that can carry script and is served from this domain: refuse one that does.
            if ($file->isValid() && ($ext === 'svg' || $guessed === 'svg' || str_ends_with($name, '.svg'))) {
                // The whole file is scanned (a script placed after the first megabyte used to pass); a very large SVG is refused.
                if ((int) $file->getSize() > self::SVG_MAX_BYTES) {
                    return CommonHelper::responseError('invalid_file_type');
                }
                $svg = (string) @file_get_contents($file->getRealPath());
                // Entities are decoded first (java&#x73;cript: is javascript:), and the tag name may carry a namespace prefix.
                $decoded = html_entity_decode($svg, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $unsafe = '/<\s*(?:[a-z0-9_-]+:)?(script|iframe|object|embed|foreignObject|handler|animate|set)\b'
                    . '|[\s\/"\']on[a-z]+\s*='
                    . '|javascript\s*:|vbscript\s*:|data\s*:\s*text\/html|<!ENTITY'
                    . '|href\s*=\s*["\']?\s*(https?:)?\/\/'
                    . '|@import|url\s*\(\s*["\']?\s*(https?:)?\/\//i';
                if (preg_match($unsafe, $svg) || preg_match($unsafe, $decoded)) {
                    return CommonHelper::responseError('invalid_file_type');
                }
            }
        }
        return $next($request);
    }

    /** Flattens nested file arrays (files[], packet_images[0][], ...). */
    private function files(array $items): array
    {
        $out = [];
        foreach ($items as $item) {
            if ($item instanceof UploadedFile) {
                $out[] = $item;
            } elseif (is_array($item)) {
                $out = array_merge($out, $this->files($item));
            }
        }
        return $out;
    }
}
