<?php

namespace App\Helpers;

use Illuminate\Http\UploadedFile;

/**
 * Checks and stores a video upload (product videos, reels).
 *
 * The type comes from the file's content (mp4 / webm / mov), never from its name. Duration and frame size are read
 * from the MP4 / MOV header (moov > mvhd, trak > tkhd) in plain PHP, so no ffmpeg is needed; for WebM, or when the
 * header cannot be read, the duration the browser measured is used (the upload form sends it). Files are stored with
 * MediaStorage, so they go to the local disk or to the external bucket (S3, R2, Spaces, Wasabi, MinIO) like images.
 */
class VideoUpload
{
    public const FORMATS = ['mp4' => 'video/mp4', 'webm' => 'video/webm', 'mov' => 'video/quicktime'];

    /** Real type of the upload: mp4 | webm | mov, or null. */
    public static function format(UploadedFile $file): ?string
    {
        $mime = strtolower((string) $file->getMimeType());
        $map = ['video/mp4' => 'mp4', 'application/mp4' => 'mp4', 'video/x-m4v' => 'mp4', 'video/webm' => 'webm', 'video/quicktime' => 'mov'];
        if (isset($map[$mime])) {
            return $map[$mime];
        }
        // Some systems report ISO media as octet-stream: look at the "ftyp" / EBML magic ourselves.
        $head = @file_get_contents($file->getRealPath(), false, null, 0, 16);
        if ($head !== false && strlen($head) >= 12) {
            if (substr($head, 4, 4) === 'ftyp') {
                return substr($head, 8, 2) === 'qt' ? 'mov' : 'mp4';
            }
            if (substr($head, 0, 4) === "\x1A\x45\xDF\xA3") {
                return 'webm';
            }
        }
        return null;
    }

    /**
     * Check an upload against the limits. Returns ['format','mime','size','duration','width','height'] or a
     * translation key (string) saying what is wrong.
     *
     * @param array $limits ['max_size_mb' => int, 'max_duration' => int seconds, 'formats' => [...]]
     */
    public static function check(?UploadedFile $file, array $limits, $clientDuration = null, $clientWidth = null, $clientHeight = null)
    {
        if (!$file || !$file->isValid()) {
            return 'video_upload_failed';
        }
        $format = self::format($file);
        $allowed = array_values(array_intersect(array_keys(self::FORMATS), (array) ($limits['formats'] ?? array_keys(self::FORMATS))));
        if (!$format || !in_array($format, $allowed, true)) {
            return 'video_format_not_allowed';
        }
        $size = (int) $file->getSize();
        if ($size <= 0 || $size > (int) $limits['max_size_mb'] * 1024 * 1024) {
            return 'video_too_large';
        }
        $meta = in_array($format, ['mp4', 'mov'], true) ? self::isoMeta($file->getRealPath()) : [];
        $duration = $meta['duration'] ?? null;
        if ($duration === null && is_numeric($clientDuration) && (float) $clientDuration > 0) {
            $duration = (float) $clientDuration;
        }
        if ($duration === null) {
            return 'video_duration_unknown';
        }
        if ($duration > (int) $limits['max_duration'] + 0.5) {
            return 'video_too_long';
        }
        $width = $meta['width'] ?? (is_numeric($clientWidth) ? (int) $clientWidth : 0);
        $height = $meta['height'] ?? (is_numeric($clientHeight) ? (int) $clientHeight : 0);
        return ['format' => $format, 'mime' => self::FORMATS[$format], 'size' => $size, 'duration' => (int) ceil($duration),
            'width' => max(0, $width), 'height' => max(0, $height)];
    }

    /** Whether width x height is close to an aspect ratio like "9:16" (5% either way). Unknown size passes. */
    public static function matchesRatio(int $width, int $height, string $ratio): bool
    {
        if ($width <= 0 || $height <= 0 || !preg_match('/^(\d+):(\d+)$/', $ratio, $m) || !(int) $m[1] || !(int) $m[2]) {
            return true;
        }
        $want = (int) $m[1] / (int) $m[2];
        return abs(($width / $height) - $want) / $want <= 0.05;
    }

    /** Store the video (and an optional poster image); returns [videoPath, thumbnailPath|null]. */
    public static function store(UploadedFile $file, string $format, string $folder, ?UploadedFile $thumb = null): array
    {
        $name = time() . '_' . bin2hex(random_bytes(6)) . '.' . $format;
        $path = MediaStorage::disk()->putFileAs($folder, $file, $name);
        $thumbPath = null;
        if ($thumb && $thumb->isValid() && $thumb->getSize() <= 5 * 1024 * 1024) {
            $thumbPath = MediaStorage::disk()->putFileAs($folder . '/thumbs', $thumb, SafeUpload::imageName($thumb, false));
        }
        return [$path, $thumbPath];
    }

    /** MP4 / MOV header: ['duration' => seconds, 'width' => px, 'height' => px] (any part may be missing). */
    public static function isoMeta(string $path): array
    {
        $fh = @fopen($path, 'rb');
        if (!$fh) {
            return [];
        }
        $out = [];
        try {
            $size = filesize($path);
            $moov = self::findBox($fh, 0, $size, 'moov');
            if (!$moov) {
                return [];
            }
            [$mStart, $mEnd] = $moov;
            if ($mvhd = self::findBox($fh, $mStart, $mEnd, 'mvhd')) {
                fseek($fh, $mvhd[0]);
                $version = ord(fread($fh, 1));
                fread($fh, 3);
                if ($version === 1) {
                    fread($fh, 16);
                    $scale = unpack('N', fread($fh, 4))[1];
                    $d = unpack('J', fread($fh, 8))[1];
                } else {
                    fread($fh, 8);
                    $scale = unpack('N', fread($fh, 4))[1];
                    $d = unpack('N', fread($fh, 4))[1];
                }
                if ($scale > 0) {
                    $out['duration'] = $d / $scale;
                }
            }
            // First track with a frame size = the video track.
            $pos = $mStart;
            while ($pos < $mEnd && !isset($out['width'])) {
                $trak = self::findBox($fh, $pos, $mEnd, 'trak');
                if (!$trak) {
                    break;
                }
                if ($tkhd = self::findBox($fh, $trak[0], $trak[1], 'tkhd')) {
                    fseek($fh, $tkhd[0]);
                    $version = ord(fread($fh, 1));
                    fread($fh, 3);
                    fread($fh, $version === 1 ? 32 : 20);    // times, track id, reserved, duration
                    fread($fh, 16);                          // reserved, layer, group, volume, reserved
                    $matrix = array_values(unpack('N9', fread($fh, 36)));
                    $w = unpack('N', fread($fh, 4))[1] >> 16;
                    $h = unpack('N', fread($fh, 4))[1] >> 16;
                    if ($w > 0 && $h > 0) {
                        // A 90° / 270° rotation matrix (a = 0, b = ±1) shows the frame sideways.
                        $a = $matrix[0] > 0x7FFFFFFF ? $matrix[0] - 0x100000000 : $matrix[0];
                        $rotated = $a === 0;
                        $out['width'] = $rotated ? $h : $w;
                        $out['height'] = $rotated ? $w : $h;
                    }
                }
                $pos = $trak[1];
            }
        } catch (\Throwable $e) {
            // An unreadable header: the caller falls back to the browser's numbers.
        } finally {
            fclose($fh);
        }
        return $out;
    }

    /** [contentStart, end] of the first $type box between $start and $end, or null. */
    private static function findBox($fh, int $start, int $end, string $type): ?array
    {
        $pos = $start;
        $guard = 0;
        while ($pos + 8 <= $end && $guard++ < 10000) {
            fseek($fh, $pos);
            $hdr = fread($fh, 8);
            if (strlen($hdr) < 8) {
                return null;
            }
            $len = unpack('N', substr($hdr, 0, 4))[1];
            $name = substr($hdr, 4, 4);
            $headerLen = 8;
            if ($len === 1) {
                $len = unpack('J', fread($fh, 8))[1];
                $headerLen = 16;
            } elseif ($len === 0) {
                $len = $end - $pos;
            }
            if ($len < $headerLen) {
                return null;
            }
            if ($name === $type) {
                return [$pos + $headerLen, min($end, $pos + $len)];
            }
            $pos += $len;
        }
        return null;
    }
}
