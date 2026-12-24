<?php

namespace App\Helpers;

use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\UploadedFile;

/**
 * One rule for naming a stored upload: the extension comes from what the file really is (its sniffed type), in lower
 * case, never from the name the client sent. A file whose content does not fit the kind asked for is refused with the
 * usual `invalid_file_type` answer. (The client extension used to be kept, so `x.SVG`, `x.svgz` or an image-named
 * script landed on the public disk under an extension the server then served as something else.)
 */
class SafeUpload
{
    private const IMAGE_TYPES = ['png', 'jpg', 'jpeg', 'jpe', 'gif', 'webp', 'ico'];
    private const DOCUMENT_TYPES = ['png', 'jpg', 'jpeg', 'jpe', 'webp', 'pdf'];
    /** Largest document kept (kilobytes would hide the unit: bytes). */
    private const DOCUMENT_MAX_BYTES = 5 * 1024 * 1024;

    private static function refuse(): never
    {
        throw new HttpResponseException(CommonHelper::responseError('invalid_file_type'));
    }

    /**
     * Extension for an image (logo, banner, brand, category ...): an image type that matches the content, or `svg` when the
     * client says svg and the content is text (BlockScriptUploads has already scanned it for script).
     */
    public static function imageExtension(UploadedFile $file, bool $allowSvg = true): string
    {
        $client = strtolower((string) $file->getClientOriginalExtension());
        $guessed = strtolower((string) $file->guessExtension());
        if ($allowSvg && in_array($client, ['svg'], true) && in_array($guessed, ['svg', 'xml', 'txt'], true)) {
            return 'svg';
        }
        if (in_array($guessed, self::IMAGE_TYPES, true)) {
            return $guessed;
        }
        self::refuse();
    }

    /** `<time>_<random>.<extension>` for an image upload. */
    public static function imageName(UploadedFile $file, bool $allowSvg = true): string
    {
        return time() . '_' . random_int(1111, 99999) . '.' . self::imageExtension($file, $allowSvg);
    }

    /** Refuse a document (identity card, address proof, licence) that is not a picture or a PDF, or is too large. */
    public static function checkDocument(UploadedFile $file): void
    {
        if (!$file->isValid() || $file->getSize() > self::DOCUMENT_MAX_BYTES
            || !in_array(strtolower((string) $file->guessExtension()), self::DOCUMENT_TYPES, true)) {
            self::refuse();
        }
    }
}
