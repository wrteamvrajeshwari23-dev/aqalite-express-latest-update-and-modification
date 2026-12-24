<?php

namespace App\Traits;

use App\Helpers\MediaStorage;

/**
 * For models with a `custom_field_values` JSON column: `custom_field_urls` maps a custom field id to a signed, short-lived
 * link for every value that is a private document (identity card, licence ...). The panels use it for the "View" links;
 * a plain /storage URL no longer exists for these files.
 */
trait HasPrivateDocumentUrls
{
    public function getCustomFieldUrlsAttribute(): array
    {
        $urls = [];
        foreach ((array) ($this->custom_field_values ?? []) as $fieldId => $value) {
            if (is_string($value) && MediaStorage::isPrivate($value)) {
                $urls[$fieldId] = MediaStorage::url($value);
            }
        }
        return $urls;
    }
}
