<?php

namespace App\Http\Controllers;

use App\Helpers\MediaStorage;
use App\Models\Setting;

/**
 * Install manifest and icons of the panel, built from Store Settings (app name and logo). The same icons are used for
 * the home screen and for link previews. Without a usable logo the files shipped in public/images are served.
 */
class PwaController extends Controller
{
    private const SIZES = [192, 512];

    public static function appName(): string
    {
        $name = isInstalled() ? (string) Setting::get_value('app_name') : '';
        $names = json_decode($name, true);
        if (is_array($names)) {
            $name = (string) ($names[app()->getLocale()] ?? $names['en'] ?? '');
        }

        return trim($name) ?: 'eMarket';
    }

    // The address changes with the logo, so browsers fetch the new icon.
    public static function iconUrl(int $size): string
    {
        $logo = isInstalled() ? (string) Setting::get_value('logo') : '';

        return url('app-icon/' . $size) . '?v=' . substr(md5($logo), 0, 8);
    }

    public function manifest()
    {
        $name = self::appName();
        $icons = [];
        foreach (['any', 'maskable'] as $purpose) {
            foreach (self::SIZES as $size) {
                $icons[] = ['src' => self::iconUrl($size), 'sizes' => "{$size}x{$size}", 'type' => 'image/png', 'purpose' => $purpose];
            }
        }
        $root = rtrim(url('/'), '/') . '/';

        return response()->json([
            'name' => $name,
            'short_name' => $name,
            'description' => $name . ' panel',
            'id' => $root,
            'start_url' => $root,
            'scope' => $root,
            'display' => 'standalone',
            'orientation' => 'any',
            'background_color' => '#ffffff',
            'theme_color' => '#FF9900',
            'icons' => $icons,
        ], 200, ['Content-Type' => 'application/manifest+json'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function icon(int $size)
    {
        abort_unless(in_array($size, self::SIZES, true), 404);
        $headers = ['Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=86400'];
        $png = $this->logoIcon($size) ?? file_get_contents(public_path("images/pwa-{$size}.png"));

        return response($png, 200, $headers);
    }

    // The logo centred on a white square. Null when there is no logo or GD cannot read it (e.g. SVG).
    private function logoIcon(int $size): ?string
    {
        $logo = isInstalled() ? (string) Setting::get_value('logo') : '';
        if ($logo === '' || !function_exists('imagecreatefromstring')) {
            return null;
        }
        try {
            $source = @imagecreatefromstring((string) MediaStorage::disk()->get($logo));
        } catch (\Throwable $e) {
            report($e);
            return null;
        }
        if (!$source) {
            return null;
        }
        $width = imagesx($source);
        $height = imagesy($source);
        // 80% of the square: round and "maskable" icons cut off the edges.
        $scale = $size * 0.8 / max($width, $height);
        $newWidth = max(1, (int) round($width * $scale));
        $newHeight = max(1, (int) round($height * $scale));

        $canvas = imagecreatetruecolor($size, $size);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled($canvas, $source, (int) (($size - $newWidth) / 2), (int) (($size - $newHeight) / 2), 0, 0, $newWidth, $newHeight, $width, $height);

        ob_start();
        imagepng($canvas);

        return ob_get_clean();
    }
}
