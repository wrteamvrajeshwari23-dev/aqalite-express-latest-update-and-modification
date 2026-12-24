<?php

namespace App\Http\Controllers\API\Customer;

use App\Helpers\CommonHelper;
use App\Helpers\HomeLayoutResolver;
use App\Http\Controllers\Controller;
use App\Http\Repository\CategoryRepository;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;

/**
 * GET customer/shop - the home payload app builds released before the Home Builder read.
 *
 * Sliders, offers, sections and the category/brand/seller/country lists now come from the module's
 * live Home Builder layout (HomeLayoutResolver::legacyShop), in the same shape as before. New clients
 * should use GET customer/home_layout.
 */
class ShopApiController extends Controller
{
    public $categoryRepository;

    public function __construct(CategoryRepository $categoryRepository)
    {
        $this->categoryRepository = $categoryRepository;
    }

    public function getShopData(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
        ], [
            'latitude.required' => __('the_latitude_field_is_required'),
            'longitude.required' => __('the_longitude_field_is_required')
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        $user_id = $request->user('api-customers') ? $request->user('api-customers')->id : 0;
        $moduleId = (int) (request()->header('X-Module-Id') ?: 1);
        $langId = app()->bound('lang_id') ? app('lang_id') : 0;

        $request->merge(['latitude' => (float) $request->latitude, 'longitude' => (float) $request->longitude]);

        // Language is part of the key: section titles are translated.
        $cacheKey = 'shop_data_' . $moduleId . '_' . $langId . '_' . $user_id . '_' . round($request->latitude, 3) . '_' . round($request->longitude, 3);

        $output = Cache::remember($cacheKey, 120, function () use ($request, $user_id, $moduleId) {
            return json_decode(json_encode($this->buildShopData($request, $user_id, $moduleId)), true);
        });

        return CommonHelper::responseWithData($output);
    }

    private function buildShopData(Request $request, $user_id, $moduleId)
    {
        $output = (new HomeLayoutResolver($moduleId))
            ->forLocation($request->latitude, $request->longitude, (int) $user_id)
            ->legacyShop();

        foreach (['category', 'brand', 'country'] as $kind) {
            $mode = Setting::get_value($kind . '_background_color_mode') ?: 'global';
            $output[$kind . '_background_color_mode'] = $mode;
            if ($mode === 'global') {
                foreach (['light', 'dark'] as $theme) {
                    $value = Setting::get_value($kind . '_background_color_' . $theme . '_theme') ?? '';
                    $output[$kind . '_background_color_' . $theme . '_theme'] = $value === 'transparent' ? '#00000000' : $value;
                }
            }
        }

        return $output;
    }
}
