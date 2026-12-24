<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Services\LanguageService;
use App\Models\Country;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Storage;

class CountryApiController extends Controller
{

    protected $languageService;

    public function __construct(LanguageService $languageService)
    {
        $this->languageService = $languageService;
    }

    public function index()
    {
        $request = request();

        if ($request->id) {

            $country = Country::with('translations')
                ->where('id', $request->id)
                ->first();

            if (!$country) {
                return CommonHelper::responseError('country_not_found');
            }

            return CommonHelper::responseWithData($country);
        }

        $countries = Country::with('translations')
            ->orderBy('id', 'asc')
            ->get();

        return CommonHelper::responseWithData($countries);
    }

    public function getCountries(Request $request)
    {
        $limit = min(max((int) $request->get('limit', 5), 1), 1000); // clamped: a caller cannot ask for every row
        $offset = $request->get('offset', 0);

        $useContentLanguage = $request->header('Content-Language') !== null
            && trim((string) $request->header('Content-Language')) !== '';

        if ($useContentLanguage) {
            $langCode = app()->has('lang_code') ? app('lang_code') : 'en';
            app()->setLocale($langCode);
        }

        $query = Country::where('status', 1)->with('translations')->orderBy('id', 'asc');

        $total = $query->count();

        $countries = $query->skip($offset)->take($limit)->get();

        if ($useContentLanguage) {
            $langId = app(LanguageService::class)->getCurrentId();
            $translatableFields = (function () {
                return $this->getTranslatableAttributes();
            })->call($countries->first() ?? new Country());

            $countries = $countries->map(function ($country) use ($langId, $translatableFields) {
                $translation = $country->getRelation('translations')->where('language_id', $langId)->first();

                $transData = ['language_id' => $langId];
                foreach ($translatableFields as $field) {
                    $transData[$field] = ($translation && !empty($translation->$field))
                        ? $translation->$field
                        : ($country->getAttributeValue($field) ?? '');
                }

                $countryArray = $country->toArray();
                $countryArray['translations'] = $transData;
                return $countryArray;
            });
        }

        return CommonHelper::responseWithData($countries, $total);
    }

    public function active(Request $request)
    {
        $countries = Country::where('status', 1)->orderBy('id', 'asc')->get();
        return CommonHelper::responseWithData($countries);
    }

    public function save(Request $request)
    {
        $defaultLanguage = $this->languageService->getDefaultLanguage();

        $translations = json_decode($request->translations, true);

        if (
            !$translations ||
            !isset($translations[$defaultLanguage->id]['name']) ||
            trim($translations[$defaultLanguage->id]['name']) == ''
        ) {
            return CommonHelper::responseError(__('default_language_required'));
        }

        $validator = Validator::make($request->all(), [
            'dial_code' => 'required',
            'code' => 'required|unique:countries,code',
            'logo' => 'required|file|mimes:jpeg,jpg,png,gif,webp',
        ]);

        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        $country = new Country();
        $country->dial_code = $request->dial_code;
        $country->code = $request->code;
        $country->status = $request->status ?? 1;

        if ($request->hasFile('logo')) {
            $file = $request->file('logo');
            $fileName = \App\Helpers\SafeUpload::imageName($file);
            $logo = \App\Helpers\MediaStorage::disk()->putFileAs('countries', $file, $fileName);
            $country->logo = $logo;
        } else {
            $country->logo = null;
        }

        // Save default name in base table
        $country->name = $translations[$defaultLanguage->id]['name'];

        $countryMode = \App\Models\Setting::moduleValue('country_background_color_mode') ?: 'global';
        if ($countryMode === 'global') {
            $country->background_color_for_light_theme = \App\Models\Setting::moduleValue('country_background_color_light_theme') ?: '';
            $country->background_color_for_dark_theme = \App\Models\Setting::moduleValue('country_background_color_dark_theme') ?: '';
        } else {
            $country->background_color_for_light_theme = $request->background_color_for_light_theme ?? (\App\Models\Setting::moduleValue('country_background_color_light_theme') ?: '');
            $country->background_color_for_dark_theme = $request->background_color_for_dark_theme ?? (\App\Models\Setting::moduleValue('country_background_color_dark_theme') ?: '');
        }

        $country->save();

        // Save translations
        foreach ($translations as $languageId => $data) {
            $country->saveTranslation($languageId, [
                'name' => $data['name'] ?? ''
            ]);
        }

        return CommonHelper::responseSuccess('country_saved_successfully');
    }
    public function update(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|exists:countries,id',
            'code' => 'nullable|unique:countries,code,' . (int) $request->id,
            'logo' => 'nullable|file|mimes:jpeg,jpg,png,gif,webp',
        ]);

        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        $country = Country::find($request->id);

        $translations = json_decode((string) $request->translations, true);
        $translations = is_array($translations) ? $translations : [];

        $defaultLanguage = $this->languageService->getDefaultLanguage();
        // Same rule as create: the default language name cannot be emptied.
        if (isset($translations[$defaultLanguage->id]) && trim((string) ($translations[$defaultLanguage->id]['name'] ?? '')) === '') {
            return CommonHelper::responseError(__('default_language_required'));
        }

        $country->dial_code = $request->dial_code ?? $country->dial_code;
        $country->code = $request->code ?? $country->code;
        $country->status = $request->status ?? $country->status;

        if ($request->hasFile('logo')) {
            @\App\Helpers\MediaStorage::delete($country->logo);

            $file = $request->file('logo');
            $fileName = \App\Helpers\SafeUpload::imageName($file);
            $logo = \App\Helpers\MediaStorage::disk()->putFileAs('countries', $file, $fileName);
            $country->logo = $logo;
        }

        // Update base name from default language
        if (isset($translations[$defaultLanguage->id]['name'])) {
            $country->name = $translations[$defaultLanguage->id]['name'];
        }

        $countryMode = \App\Models\Setting::moduleValue('country_background_color_mode') ?: 'global';
        if ($countryMode === 'global') {
            $country->background_color_for_light_theme = \App\Models\Setting::moduleValue('country_background_color_light_theme') ?: '';
            $country->background_color_for_dark_theme = \App\Models\Setting::moduleValue('country_background_color_dark_theme') ?: '';
        } else {
            $country->background_color_for_light_theme = $request->background_color_for_light_theme ?? $country->background_color_for_light_theme;
            $country->background_color_for_dark_theme = $request->background_color_for_dark_theme ?? $country->background_color_for_dark_theme;
        }

        $country->save();

        foreach ($translations as $languageId => $data) {
            $country->saveTranslation($languageId, [
                'name' => $data['name'] ?? ''
            ]);
        }

        return CommonHelper::responseSuccess('country_updated_successfully');
    }

    public function delete(Request $request)
    {
        if (isset($request->id)) {
            $country = Country::find($request->id);
            if ($country) {
                // A country that still has cities is not deleted.
                try {
                    if (\Illuminate\Support\Facades\Schema::hasColumn('cities', 'country_id')
                        && \Illuminate\Support\Facades\DB::table('cities')->where('country_id', (int) $country->id)->exists()) {
                        return CommonHelper::responseError('country_has_cities_and_cannot_be_deleted');
                    }
                } catch (\Throwable $e) {
                    // cities table unreadable: no dependency to report
                }
                $logo = trim((string) $country->logo);
                $country->delete(); // translations cascade
                // Its logo goes too (server, external storage, Media library) unless another country uses the file.
                if ($logo !== '' && !preg_match('#^https?://#i', $logo) && !Country::where('logo', $logo)->exists()) {
                    \App\Services\ProductDeletionService::deleteFiles([$logo]);
                }
                return CommonHelper::responseSuccess('country_deleted_successfully');
            } else {
                return CommonHelper::responseSuccess('country_already_deleted');
            }
        }
    }
}
