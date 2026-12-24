<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class PopupApiController extends Controller
{
    public function index()
    {
        $popup_array = array(
            "popup_enabled" => 0,
            "popup_always_show_home" => 0,
            "popup_type" => "",
            "popup_type_id" => "",
            "popup_slug" => "",
            "popup_url" => "",
            "popup_image" => "",
            "popup_start_date" => "",
            "popup_end_date" => "",
            "popup_visibility" => ""
        );
        $variables = array_keys($popup_array);
        $settings = Setting::whereIn('variable',$variables )->get();
        $imageArray = array("popup_image");
        $data = array();
        foreach ($settings as $setting){
            if(in_array($setting->variable,$imageArray)){
                $data[$setting->variable] = CommonHelper::getImage($setting->value);
            }else{
                $data[$setting->variable] = $setting->value;
            }
        }
        // Saved before Visibility existed: dates set = scheduled, otherwise permanent.
        if (!in_array($data['popup_visibility'] ?? '', ['permanent', 'scheduled'], true)) {
            $data['popup_visibility'] = (($data['popup_start_date'] ?? '') !== '' || ($data['popup_end_date'] ?? '') !== '') ? 'scheduled' : 'permanent';
        }
        return CommonHelper::responseWithData($data);
    }

    public function save(Request $request)
    {
        $popup_image = Setting::get_value("popup_image");
        $needsDates = $request->input('popup_visibility') === 'scheduled' && (string) $request->input('popup_enabled') === '1';

        $validator = Validator::make($request->all(),[
            'popup_enabled' => 'required',
            'popup_always_show_home' => 'required',
            'popup_type' => 'required',
            'popup_type_id' => 'required_if:popup_type,category,product',
            'popup_url' => 'required_if:popup_type,==,popup_url|nullable|url:http,https',
            // EM-140: only an uploaded picture is accepted (request text is refused, never stored as a path). With a picture
            // already saved the field is optional; with none it is required.
            'popup_image' => (blank($popup_image) || in_array(trim((string) $popup_image), ['null', 'undefined'], true))
                ? 'required|file|mimes:jpeg,jpg,png,gif,webp'
                : 'nullable|file|mimes:jpeg,jpg,png,gif,webp',
            'popup_visibility' => 'nullable|in:permanent,scheduled',
            // Scheduled needs both dates (only while the popup is on); Permanent clears them below.
            'popup_start_date' => ['nullable', 'date', Rule::requiredIf($needsDates)],
            'popup_end_date' => ['nullable', 'date', 'after_or_equal:popup_start_date', Rule::requiredIf($needsDates)],
        ],[
            'popup_type_id.required_if' => 'The '.$request->popup_type.' field is required when type is '.$request->popup_type.'.',
            'popup_url.required_if' => __('the_link_field_is_required_when_type_is_popup_url'),
            'popup_url.url' => __('the_link_must_be_a_valid_url'),
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        if($request->hasFile('popup_image'))
        {
            $file = $request->file('popup_image');
            $fileName = time().'_popup_'.random_int(1111,99999).'.'.\App\Helpers\SafeUpload::imageExtension($file);
            $popupImage = \App\Helpers\MediaStorage::disk()->putFileAs('offers', $file,$fileName);
        }
        // Determine which fields should be cleared based on the selected type.
        $type = $request->popup_type;
        $clearKeys = [];
        if (in_array($type, ['default', 'popup_url'])) {
            $clearKeys[] = 'popup_type_id'; // no category/product needed
        }
        if (in_array($type, ['default', 'category', 'product'])) {
            $clearKeys[] = 'popup_url'; // no URL needed
        }
        // Permanent: no schedule, so the saved dates are cleared (customer API and scheduler stop using them).
        if ($request->input('popup_visibility', 'scheduled') === 'permanent') {
            $clearKeys[] = 'popup_start_date';
            $clearKeys[] = 'popup_end_date';
        }

        $popupKeys = ['popup_enabled', 'popup_always_show_home', 'popup_type', 'popup_type_id', 'popup_slug',
            'popup_url', 'popup_image', 'popup_start_date', 'popup_end_date', 'popup_visibility'];
        foreach ($request->all() as $key => $value) {
            if (!in_array($key, $popupKeys, true)) {
                continue;
            }
            // The picture changes only through an upload (handled above); a text value for it is ignored.
            if ($key === 'popup_image' && !isset($popupImage)) {
                continue;
            }
            // Force stale type-specific keys to empty — ignore whatever the request sent
            if (in_array($key, $clearKeys)) {
                $value = '';
            } else {
                $value = $value ?? '';
            }

            $setting = Setting::where('variable', $key)->first();
            if ($setting) {
                if ($key == 'popup_image' && $request->hasFile('popup_image') && isset($popupImage)
                    && $setting->value != '' && $setting->value != 'null' && $setting->value != 'undefined') {
                    @\App\Helpers\MediaStorage::delete($setting->value);
                } elseif ($key == 'popup_image') {
                    $value = $popup_image;
                }
                $setting->variable = $key;
                $setting->value = ($key == 'popup_image' && isset($popupImage)) ? $popupImage : $value;
                $setting->save();
            } else {
                $setting = new Setting();
                $setting->variable = $key;
                $setting->value = ($key == 'popup_image' && isset($popupImage)) ? $popupImage : $value;
                $setting->save();
            }
        }
        return CommonHelper::responseSuccess('popup_image_saved_successfully');
    }
}
