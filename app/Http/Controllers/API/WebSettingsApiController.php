<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class WebSettingsApiController extends Controller
{
    /** Every setting this screen reads and writes, with its empty value. Also the allow-list for save(). */
    private function defaultSettings(): array
    {
        return array(
            "site_title" => "",
            "website_url" => "",

            "category_background_color_light_theme" => "",
            "category_background_color_dark_theme" => "",
            "brand_background_color_light_theme" => "",
            "brand_background_color_dark_theme" => "",
            "country_background_color_light_theme" => "",
            "country_background_color_dark_theme" => "",
            "category_background_color_mode" => "global",
            "brand_background_color_mode" => "global",
            "country_background_color_mode" => "global",

            "app_title" => "",
            "app_tagline" => "",
            "app_short_description" => "",

            "is_android_app" => 0,
            "android_app_url" => "",
            "play_store_logo" => "",

            "is_ios_app" => 0,
            "ios_app_url" => "",
            "ios_store_logo" => "",

            "copyright_details" => "",

            "common_meta_title" => "",
            "common_meta_description" => "",

            "favicon" => "",
            "web_logo" => "",
            "dark_web_logo" => "",
            "placeholder_image" => "",
            "loading" => "",

            "website_mode" => "",
            "website_mode_remark" => ""

        );
    }

    public function index()
    {
        $settingsArray = $this->defaultSettings();
        $variables = array_keys($settingsArray);

        $settings = Setting::whereIn('variable', $variables)->get();

        foreach ($settings as $setting) {
            if (array_key_exists($setting->variable, $settingsArray)) {
                $settingsArray[$setting->variable] = $setting->value;
            }
        }
        // Items background colours of the brands are per module: this module's own value (else the old shared one).
        foreach (Setting::MODULE_WISE as $key) {
            $settingsArray[$key] = Setting::moduleValue($key) ?: $settingsArray[$key];
        }

        $data = array(
            "settingsObject" => $settingsArray,
            "settings" => $settings
        );
        return CommonHelper::responseWithData($data);
    }

    public function save(Request $request)
    {
        $translatable = [
            'site_title',
            'common_meta_title',
            'common_meta_description',
            'website_mode_remark',
            'app_title',
            'app_short_description',
        ];

        $validator = Validator::make($request->all(), [
            'site_title' . config('app.default_language') => 'sometimes|required|string',
            'common_meta_title' . config('app.default_language') => 'sometimes|required|string',
            'common_meta_description' . config('app.default_language') => 'sometimes|required|string',
            'website_url' => 'sometimes|required|url',
            'android_app_url' => ['required_if:is_android_app,1'],
            'play_store_logo' => $request->hasFile('play_store_logo') ? 'mimes:jpeg,jpg,png,gif,webp' : '',
            'ios_app_url' => ['required_if:is_ios_app,1'],
            'ios_store_logo' => $request->hasFile('ios_store_logo') ? 'mimes:jpeg,jpg,png,gif,webp' : '',

            'favicon' => $request->hasFile('favicon') ? 'mimes:jpeg,jpg,png,gif,webp' : '',
            'web_logo' => $request->hasFile('web_logo') ? 'mimes:jpeg,jpg,png,gif,webp,svg' : '',
            'dark_web_logo' => $request->hasFile('dark_web_logo') ? 'mimes:jpeg,jpg,png,gif,webp,svg' : '',
            'placeholder_image' => $request->hasFile('placeholder_image') ? 'mimes:jpeg,jpg,png,gif,webp' : '',
            'loading' => $request->hasFile('loading') ? 'mimes:jpeg,jpg,png,gif,webp' : '',
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        $filePaths = array();

        if ($request->hasFile('play_store_logo')) {
            $file = $request->file('play_store_logo');
            $fileName = \App\Helpers\SafeUpload::imageName($file);
            $play_store_logo = \App\Helpers\MediaStorage::disk()->putFileAs('front_end/play_store_logo', $file, $fileName);
            $filePaths['play_store_logo'] = $play_store_logo;
        }

        if ($request->hasFile('ios_store_logo')) {
            $file = $request->file('ios_store_logo');
            $fileName = \App\Helpers\SafeUpload::imageName($file);
            $favicon = \App\Helpers\MediaStorage::disk()->putFileAs('front_end/ios_store_logo', $file, $fileName);
            $filePaths['ios_store_logo'] = $favicon;
        }
        if ($request->hasFile('favicon')) {
            $file = $request->file('favicon');
            $fileName = \App\Helpers\SafeUpload::imageName($file);
            $favicon = \App\Helpers\MediaStorage::disk()->putFileAs('front_end/favicon', $file, $fileName);
            $filePaths['favicon'] = $favicon;
        }
        if ($request->hasFile('web_logo')) {
            $file = $request->file('web_logo');
            $fileName = \App\Helpers\SafeUpload::imageName($file);
            $web_logo = \App\Helpers\MediaStorage::disk()->putFileAs('front_end/web_logo', $file, $fileName);
            $filePaths['web_logo'] = $web_logo;
        }
        if ($request->hasFile('dark_web_logo')) {
            $file = $request->file('dark_web_logo');
            $fileName = \App\Helpers\SafeUpload::imageName($file);
            $dark_web_logo = \App\Helpers\MediaStorage::disk()->putFileAs('front_end/web_logo', $file, $fileName);
            $filePaths['dark_web_logo'] = $dark_web_logo;
        }
        if ($request->hasFile('placeholder_image')) {
            $file = $request->file('placeholder_image');
            $fileName = \App\Helpers\SafeUpload::imageName($file);
            $placeholder_image = \App\Helpers\MediaStorage::disk()->putFileAs('front_end/placeholder_image', $file, $fileName);
            $filePaths['placeholder_image'] = $placeholder_image;
        }
        // Only this screen's own settings are written. Any other key in the request (SMTP, AI, payment ...) is ignored:
        // before, every posted key went to Setting::firstOrNew, so a "general_settings" holder could set any setting.
        $allowedKeys = array_keys($this->defaultSettings());
        foreach ($request->all() as $key => $value) {
            if (!in_array($key, $allowedKeys, true)) {
                continue;
            }

            $is_file_selected = false;

            if (
                in_array($key, ['play_store_logo', 'ios_store_logo', 'favicon', 'web_logo', 'dark_web_logo', 'placeholder_image'])
                && isset($filePaths[$key])
            ) {
                $is_file_selected = true;
                $value = $filePaths[$key];
            }

            // A file-typed setting changes only by a real upload; text sent under its name is ignored (it used to be
            // stored as the path, and a later upload then deleted whatever file that path pointed at).
            if (!$is_file_selected && in_array($key, ['play_store_logo', 'ios_store_logo', 'favicon', 'web_logo', 'dark_web_logo', 'placeholder_image'])) {
                continue;
            }

            // Module-wise settings are written under `<variable>_<module id>`, so another module keeps its own value.
            $storeAs = in_array($key, Setting::MODULE_WISE, true) ? $key . '_' . Setting::requestModuleId() : $key;
            $setting = Setting::firstOrNew(['variable' => $storeAs]);
            $replacedFile = $is_file_selected ? $setting->value : null;

            if (in_array($key, $translatable)) {

                $value = $this->cleanMultilangValue(
                    $request->$key,
                    $setting->value
                );

                // Literal '{}', not json_encode([]) - PHP can't tell an empty associative array
                // from an empty indexed array, so json_encode([]) would produce "[]" here, which
                // is exactly the corruption this field type must never end up storing.
                $setting->value = $value !== '' ? $value : '{}';
            } else {

                $setting->value = $value ?? "";
            }

            $setting->save();
            if ($replacedFile) {
                // Replaced logo/favicon/placeholder: the previous upload goes unless still used elsewhere.
                \App\Services\MediaUsageService::deleteReplaced($replacedFile, $setting->value);
            }
        }

        // Flowchart Sync: When saving global colors, update existing items in the database
        $categoryMode = Setting::moduleValue('category_background_color_mode') ?: 'global';
        if ($categoryMode === 'global') {
            $catLight = Setting::moduleValue('category_background_color_light_theme') ?: '';
            $catDark = Setting::moduleValue('category_background_color_dark_theme') ?: '';
            \App\Models\Category::query()->update([
                'background_color_for_light_theme' => $catLight,
                'background_color_for_dark_theme' => $catDark
            ]);
        }

        $brandMode = Setting::moduleValue('brand_background_color_mode') ?: 'global';
        if ($brandMode === 'global') {
            $brandLight = Setting::moduleValue('brand_background_color_light_theme') ?: '';
            $brandDark = Setting::moduleValue('brand_background_color_dark_theme') ?: '';
            \App\Models\Brand::query()->update([
                'background_color_for_light_theme' => $brandLight,
                'background_color_for_dark_theme' => $brandDark
            ]);
        }

        // Countries are shared by every module (no module_id), so their stored colours are shared too: the global colour is
        // copied onto the rows only while no other module keeps its own item-wise colours there.
        $countryMode = Setting::moduleValue('country_background_color_mode') ?: 'global';
        $otherItemWise = false;
        if (\Illuminate\Support\Facades\Schema::hasTable("modules")) {
            foreach (\Illuminate\Support\Facades\DB::table("modules")->where('id', '!=', Setting::requestModuleId())->pluck('id') as $otherId) {
                if ((Setting::moduleValue('country_background_color_mode', $otherId) ?: 'global') === 'item-wise') {
                    $otherItemWise = true;
                }
            }
        }
        if ($countryMode === 'global' && !$otherItemWise) {
            $countryLight = Setting::moduleValue('country_background_color_light_theme') ?: '';
            $countryDark = Setting::moduleValue('country_background_color_dark_theme') ?: '';
            \App\Models\Country::query()->update([
                'background_color_for_light_theme' => $countryLight,
                'background_color_for_dark_theme' => $countryDark
            ]);
        }

        return CommonHelper::responseSuccess('web_settings_saved_successfully');
    }

    private function cleanMultilangValue($value, $oldValue = null)
    {
        if (empty($value)) {
            return "";
        }

        $decoded = json_decode((string) $value, true);
        // Check the new value's decode before decoding the old one (that would overwrite json_last_error, and an
        // empty old value - first save - made every per-language value fall through to a plain string).
        $decodedOk = json_last_error() === JSON_ERROR_NONE;
        $existing = json_decode((string) ($oldValue ?? ''), true);
        $existing = is_array($existing) ? $existing : [];

        if ($decodedOk && is_array($decoded)) {

            foreach ($decoded as $lang => $text) {

                if ($text === null || $text === '') {
                    unset($existing[$lang]);
                    continue;
                }

                $text = preg_replace('/\r\n|\r|\n/', ' ', $text);
                $text = preg_replace('/\s+/', ' ', $text);

                $existing[$lang] = trim($text);
            }

            // JSON_FORCE_OBJECT: when the last remaining language's text gets cleared above,
            // $existing becomes an empty PHP array - json_encode() alone can't distinguish that
            // from an empty *indexed* array and outputs "[]" instead of "{}", corrupting this
            // lang-code-keyed field into a value every other read site can't parse as expected.
            return json_encode(
                $existing,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_FORCE_OBJECT
            );
        }

        return trim($value);
    }

    // Website loader disabled (2 Dec 2026).
    // /**
    //  * Website loader (Web Settings > Website Loader): a light and a dark image for the active module (X-Module-Id).
    //  * Website only: sent to the website by GET /api/theme?platform=website, never to the apps or the panel.
    //  */
    // private function loaderModule(Request $request): ?\App\Models\Module
    // {
    //     $moduleId = (int) ($request->header('X-Module-Id') ?? $request->input('module_id') ?? 1);

    //     return \App\Models\Module::find($moduleId > 0 ? $moduleId : 1);
    // }

    // private function loaderPayload(\App\Models\Module $module): array
    // {
    //     $theme = app(\App\Services\ThemeService::class);
    //     $paths = $theme->getWebLoaderPaths($module->id);
    //     $urls = $theme->getWebLoader($module->id);
    //     $data = ['module_id' => $module->id, 'module_name' => $module->name];
    //     foreach (\App\Services\ThemeService::WEB_LOADER_THEMES as $mode) {
    //         $data[$mode] = $paths[$mode] ? ['path' => $paths[$mode], 'url' => $urls[$mode]] : null;
    //     }

    //     return $data;
    // }

    // public function loader(Request $request)
    // {
    //     $module = $this->loaderModule($request);
    //     if (!$module) {
    //         return CommonHelper::responseError(__('module_not_found'));
    //     }

    //     return CommonHelper::responseWithData($this->loaderPayload($module));
    // }

    // /**
    //  * Save the active module's loader images. Files: web_loader_light / web_loader_dark (GIF, SVG or WebP, max 2 MB).
    //  * remove_web_loader_light / remove_web_loader_dark = 1 clears that image. A replaced or removed file is deleted.
    //  */
    // public function saveLoader(Request $request)
    // {
    //     $module = $this->loaderModule($request);
    //     if (!$module) {
    //         return CommonHelper::responseError(__('module_not_found'));
    //     }

    //     $rules = [];
    //     foreach (\App\Services\ThemeService::WEB_LOADER_THEMES as $mode) {
    //         $rules["web_loader_{$mode}"] = ['nullable', 'file', 'mimes:gif,svg,webp', 'max:2048'];
    //     }
    //     $validator = Validator::make($request->all(), $rules, [
    //         'web_loader_light.mimes' => __('web_loader_invalid_type'),
    //         'web_loader_dark.mimes' => __('web_loader_invalid_type'),
    //         'web_loader_light.max' => __('web_loader_too_large'),
    //         'web_loader_dark.max' => __('web_loader_too_large'),
    //     ]);
    //     if ($validator->fails()) {
    //         return CommonHelper::responseError($validator->errors()->first());
    //     }

    //     $theme = app(\App\Services\ThemeService::class);
    //     $oldPaths = $theme->getWebLoaderPaths($module->id);
    //     $changed = false;

    //     foreach (\App\Services\ThemeService::WEB_LOADER_THEMES as $mode) {
    //         $key = "web_loader_{$mode}";
    //         $newPath = null;
    //         if ($request->hasFile($key)) {
    //             $file = $request->file($key);
    //             $newPath = \App\Helpers\MediaStorage::disk()->putFileAs('front_end/web_loader', $file, \App\Helpers\SafeUpload::imageName($file));
    //             $theme->putSetting($key, $newPath, $module->id);
    //         } elseif ($request->boolean("remove_{$key}") && $oldPaths[$mode]) {
    //             $theme->deleteSetting($key, $module->id);
    //         } else {
    //             continue;
    //         }
    //         $changed = true;
    //         if ($oldPaths[$mode]) {
    //             \App\Services\MediaUsageService::deleteReplaced($oldPaths[$mode], $newPath);
    //         }
    //     }

    //     if ($changed) {
    //         // Clients refresh their cached theme when theme_updated_at changes.
    //         $theme->touchThemeUpdatedAt($module->id);
    //     }

    //     return CommonHelper::responseSuccessWithData(__('web_loader_updated'), $this->loaderPayload($module));
    // }
}
