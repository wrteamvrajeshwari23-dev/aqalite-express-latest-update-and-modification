<?php

namespace App\Console\Commands;

use App\Models\Language;
use App\Models\SupportedLanguage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Fills admin-panel translations for a language from a JSON file (key => text).
 * Only keys that are missing, or still hold the English text, are written; real translations are never overwritten.
 * Dry run by default. Example: php artisan lang:fill ar docs/translations/ar_panel_settings.json --apply
 */
class FillLanguageKeys extends Command
{
    protected $signature = 'lang:fill {code : Language code, e.g. ar} {file : JSON file of key => translation} {--apply : Write the changes (default is a dry run)}';

    protected $description = 'Fill missing or still-English admin panel translations of a language from a JSON file';

    /** @return array{0: array, 1: int} the data with missing / still-English keys filled, and how many */
    private function fill(array $data, array $patch, array $english, bool $verbose): array
    {
        $changed = 0;
        foreach ($patch as $key => $text) {
            $current = $data[$key] ?? null;
            if ($current === null || $current === '' || $current === ($english[$key] ?? null)) {
                if ($verbose) {
                    $this->line('set   ' . $key . '  =>  ' . $text);
                }
                $data[$key] = $text;
                $changed++;
            }
        }
        return [$data, $changed];
    }

    public function handle(): int
    {
        $code = (string) $this->argument('code');
        $file = (string) $this->argument('file');
        $apply = (bool) $this->option('apply');

        $patch = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (!is_array($patch)) {
            $this->error("Cannot read a JSON object from {$file}");
            return self::FAILURE;
        }
        $english = json_decode((string) file_get_contents(resource_path('lang/en.json')), true) ?: [];
        $path = resource_path("lang/{$code}.json");
        if (!is_file($path)) {
            $this->error("resources/lang/{$code}.json not found: add the language in the panel first.");
            return self::FAILURE;
        }

        // 1. The server file the panel reads (/js/lang).
        $fileData = json_decode((string) file_get_contents($path), true);
        $fileData = is_array($fileData) ? $fileData : [];
        [$fileData, $changed] = $this->fill($fileData, $patch, $english, true);
        $this->info($changed . ' of ' . count($patch) . ' keys ' . ($apply ? 'written to ' : 'to write to ') . "resources/lang/{$code}.json" . ($apply ? '.' : ' (dry run, use --apply).'));

        if ($apply && $changed) {
            file_put_contents($path, json_encode($fileData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
            Cache::forget('lang.js.' . $code);
        }

        // 2. The copy kept in the database (Languages page), when there is one.
        try {
            $supported = SupportedLanguage::where('code', $code)->first();
            $language = $supported
                ? Language::where('supported_language_id', $supported->id)->where('system_type', Language::$systemTypeAdminPanel)->first()
                : null;
            if ($language) {
                $dbData = json_decode((string) $language->json_data, true);
                [$dbData, $dbChanged] = $this->fill(is_array($dbData) ? $dbData : [], $patch, $english, false);
                $this->info("{$dbChanged} keys " . ($apply ? 'updated' : 'to update') . ' in the Languages page copy.');
                if ($apply && $dbChanged) {
                    $language->json_data = json_encode($dbData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    $language->save();
                }
            }
        } catch (\Throwable $e) {
            $this->warn('Languages page copy not updated: ' . $e->getMessage());
        }

        return self::SUCCESS;
    }
}
