<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\Language;
use App\Models\SupportedLanguage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;
class LanguageApiController extends Controller
{
    public function index(){

        $sql = Language::leftJoin("supported_languages", "supported_languages.id", "languages.supported_language_id", "languages.display_name");
       
        $languages = $sql->orderBy('languages.id','DESC')->get(['languages.id','supported_language_id','name','code','type','system_type','is_default','status','json_data','display_name']);
        return CommonHelper::responseWithData($languages);
    }

    public function getSupportedLanguages(){
        $data["system_types"] = Language::get_system_types();
        $data["supported_languages"] = SupportedLanguage::orderBy('name','ASC')->get();
        return CommonHelper::responseWithData($data);
    }

    public function getSystemLanguages(Request $request){ 

        $validator = Validator::make($request->all(),[
            'system_type' => 'required',
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }
        $query = Language::where('system_type', $request->system_type)->where('status', 1)->leftJoin("supported_languages", "supported_languages.id", "languages.supported_language_id");

        if((isset($request->id) && $request->id != 0) || (isset($request->is_default) && $request->is_default != 0)){
            if(isset($request->id) && $request->id != 0){
                $query = $query->where('languages.id',$request->id);
            }else if(isset($request->is_default) && $request->is_default != 0){
                $query = $query->where('is_default', $request->is_default);
            }

            // Include supported_language_id to find admin lang for FCM
            $language = $query->first(['languages.id','languages.supported_language_id','name','code','type','system_type','is_default','json_data','display_name']);
            if($language){
                $language->json_data = json_decode($language->json_data);
                
                // Add admin_lang_id_for_fcm: language ID of system_type=4 with same supported_language_id
                // This is used to store the correct admin panel language ID for FCM notifications
                $language->admin_lang_id_for_fcm = $this->getAdminLangIdForFcm($language->supported_language_id);
                unset($language->supported_language_id);

                $total = $language->count();
                return CommonHelper::responseWithData($language, $total);
            }else{
                return CommonHelper::responseError('language_not_found');
            }
        }

        // Include supported_language_id to find admin lang for FCM
        $languages = $query->orderBy('id','ASC')->get(['languages.id','languages.supported_language_id','name','code','type','system_type','is_default','display_name']);
        if(count($languages) == 0){
            return CommonHelper::responseError('language_not_found');
        }
        
        foreach($languages as $lang){
            $lang->admin_lang_id_for_fcm = $this->getAdminLangIdForFcm($lang->supported_language_id);
            unset($lang->supported_language_id);
        }
        
        return CommonHelper::responseWithData($languages, $languages->count());
    }
    
    private function getAdminLangIdForFcm($supportedLanguageId): ?int
    {
        if (empty($supportedLanguageId)) {
            return null;
        }
        
        // Find language with system_type=4 (admin panel) that has the same supported_language_id
        return Language::where('system_type', 4)
            ->where('supported_language_id', $supportedLanguageId)
            ->where('status', 1)
            ->value('id');
    }

    public function save(Request $request){

        // Get all system types dynamically
        $systemTypesArray = Language::get_system_types();
        $systemTypes = array_column($systemTypesArray, 'id');
        
        $validationRules = [
            'supported_language' => 'required|exists:supported_languages,id',
        ];
        
        foreach ($systemTypes as $systemTypeId) {
            $validationRules['json_data_' . $systemTypeId] = 'required';
        }
        
        $validator = Validator::make($request->all(), $validationRules);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        $is_default = $request->is_default ?? 0;
        $requestStatus = $request->status ?? 1;
     
        // Validate: Default language must always have status = 1
        if ($is_default == 1 && $requestStatus == 0) {
            return CommonHelper::responseError('default_language_must_be_active_cannot_set_inactive_language_as_default');
        }
     
        // Restrict duplicate: same supported_language_id + system_type cannot exist multiple times.
        // Checked before the default is moved, or a rejected duplicate left no default language at all.
        $exists = Language::where('supported_language_id', $request->supported_language)
            ->whereIn('system_type', $systemTypes)
            ->exists();
        if ($exists) {
            return CommonHelper::responseError('language_already_exists');
        }

        $previousDefaultIds = [];
        if (isset($request->is_default) && $request->is_default == 1) {
            $previousDefaultIds = Language::where('is_default', 1)->pluck('id')->all();
            Language::where('is_default', 1)->update(['is_default' => 0]);
        }
       
        try{
            $supportedLanguage = SupportedLanguage::find($request->supported_language);
            $code = $supportedLanguage ? $supportedLanguage->code : null;

            foreach ($systemTypes as $systemType) {
                $jsonDataKey = 'json_data_' . $systemType;
                $jsonData = $request->input($jsonDataKey);
                
                if (empty($jsonData)) {
                    continue;
                }
                
                $language = new Language();
                $language->system_type = $systemType;
                $language->supported_language_id = $request->supported_language;
                $language->json_data = $jsonData;
                $language->display_name = $request->display_name;
                $language->is_default = $is_default;
                $language->status = ($is_default == 1) ? 1 : $requestStatus;
                
                $language->save();

                if ($systemType == Language::$systemTypeAdminPanel && $code) {
                    $this->writeLanguageFile($code, $jsonData);
                }
            }
            
            return CommonHelper::responseSuccess('language_saved_successfully');
        }catch ( \Exception $e){
            // A failed save must not leave the store without a default language.
            if ($previousDefaultIds) {
                Language::whereIn('id', $previousDefaultIds)->update(['is_default' => 1]);
            }
            return CommonHelper::responseError('error_saving_language');
        }
    }

    /**
     * Admin-panel translations live in resources/lang/{code}.json (server messages and the panel's start texts use
     * them). Only en.json ships with the code; every other file is written here when an admin adds or edits a
     * language. The upload is merged over the existing file: values it contains are updated, keys it lacks are kept,
     * so a partial upload never drops keys and English stays the complete base.
     */
    private function writeLanguageFile(?string $code, $jsonData): void
    {
        // The code becomes part of a file path: letters, digits, - and _ only ("../x" would write outside the lang folder).
        if (!$code || !preg_match('/^[A-Za-z0-9_-]{1,20}$/', $code)) {
            return;
        }
        $incoming = is_array($jsonData) ? $jsonData : json_decode((string) $jsonData, true);
        if (!is_array($incoming)) {
            return;
        }
        $path = resource_path("lang/$code.json");
        $existing = file_exists($path) ? (json_decode((string) file_get_contents($path), true) ?: []) : [];
        file_put_contents($path, json_encode(array_merge($existing, $incoming), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . "\n");
        \Illuminate\Support\Facades\Cache::forget('lang.js.' . $code);
    }

    public function update(Request $request){
        $validator = Validator::make($request->all(), [
            'system_type' => 'required',
            'supported_language' => 'required',
            'json_data' => 'required'
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }
        if(isset($request->id)){

            $language = Language::find($request->id);
            
            if (!$language) {
                return CommonHelper::responseError('language_not_found');
            }

            $requestStatus = $request->status ?? $language->status;
            $requestIsDefault = isset($request->is_default) ? $request->is_default : $language->is_default;
            
            if ($requestStatus == 0 && ($requestIsDefault == 1 || $language->is_default == 1)) {
                return CommonHelper::responseError('default_language_must_be_active_cannot_deactivate_default_language');
            }
            
            if ($requestStatus == 0) {
                $activeLanguagesCount = Language::where('system_type', $request->system_type)
                    ->where('status', 1)
                    ->where('id', '!=', $request->id)
                    ->count();
                
                if ($activeLanguagesCount == 0) {
                    return CommonHelper::responseError('at_least_one_language_must_be_active_for_this_system_type');
                }
            }

            if (isset($request->is_default) && $request->is_default == 1) {
                if ($requestStatus == 0) {
                    return CommonHelper::responseError('default_language_must_be_active_cannot_set_inactive_language_as_default');
                }
            }

            if (isset($request->is_default) && $request->is_default == 0) {
                $supportedLanguageId = $request->supported_language;
                
                $defaultLanguagesCount = Language::where('system_type', $request->system_type)
                    ->where('is_default', 1)
                    ->where('supported_language_id', '!=', $supportedLanguageId)
                    ->count();
                
                if ($defaultLanguagesCount == 0) {
                    return CommonHelper::responseError('at_least_one_language_must_be_default_for_this_system_type');
                }
            }

            // Clearing the old default and saving the new one is one unit: a failed save must not leave the
            // store with no default language.
            \Illuminate\Support\Facades\DB::beginTransaction();
            try {
            if(isset($request->is_default) && $request->is_default == 1){
                Language::where('is_default', 1)->update(['is_default' => 0]);
                
                $supportedLanguageId = $request->supported_language;
                Language::where('supported_language_id', $supportedLanguageId)
                    ->update(['is_default' => 1, 'status' => 1]);
                
                $requestStatus = 1;
            } else {
                $supportedLanguageId = $request->supported_language;
                Language::where('supported_language_id', $supportedLanguageId)
                    ->update(['is_default' => 0]);
            }

            $language->system_type = $request->system_type;
            $language->supported_language_id = $request->supported_language;
            $language->json_data = $request->json_data;
            $language->display_name = $request->display_name;
            $language->is_default = isset($request->is_default) ? $request->is_default : $language->is_default;
            $finalIsDefault = isset($request->is_default) ? $request->is_default : $language->is_default;
            $language->status = ($finalIsDefault == 1) ? 1 : $requestStatus;
            $language->save();
            
            $supportedLanguageId = $request->supported_language;
            Language::where('supported_language_id', $supportedLanguageId)
                ->update(['display_name' => $request->display_name]);

            // Keep the server-side file in step with the panel (was only written when a language was created).
            if ((int) $request->system_type === (int) Language::$systemTypeAdminPanel) {
                $supported = SupportedLanguage::find($request->supported_language);
                $this->writeLanguageFile($supported ? $supported->code : null, $request->json_data);
            }
            \Illuminate\Support\Facades\DB::commit();
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\DB::rollBack();
                \Illuminate\Support\Facades\Log::error('Language update failed: ' . $e->getMessage());
                return CommonHelper::responseError('error_saving_language');
            }
        }
        
        return CommonHelper::responseSuccess('language_updated_successfully');
    }

    public function updateJson(Request $request){
        $validator = Validator::make($request->all(), [
            'system_type' => 'required',
            'supported_language' => 'required',
            'json_data' => 'required'
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        try {
            $supportedLanguage = SupportedLanguage::find($request->supported_language);
            $code = $supportedLanguage ? $supportedLanguage->code : null;

            if(isset($request->id) && $request->id){
                // Update existing record
                $language = Language::find($request->id);
                if (!$language) {
                    return CommonHelper::responseError('language_not_found_2');
                }
                
                if ($language->is_default == 1 && isset($request->status) && $request->status == 0) {
                    return CommonHelper::responseError('default_language_must_be_active_cannot_deactivate_default_language');
                }
                
                $language->json_data = $request->json_data;
                if ($language->is_default == 1) {
                    $language->status = 1;
                } else if (isset($request->status)) {
                    $language->status = $request->status;
                }
                $language->save();
            } else {
                $is_default = $request->is_default ?? 0;
                $requestStatus = $request->status ?? 1;
                
                if ($is_default == 1 && $requestStatus == 0) {
                    return CommonHelper::responseError('default_language_must_be_active_cannot_set_inactive_language_as_default');
                }
                
                $language = new Language();
                $language->system_type = $request->system_type;
                $language->supported_language_id = $request->supported_language;
                $language->json_data = $request->json_data;
                $language->display_name = $request->display_name ?? '';
                $language->is_default = $is_default;
                $language->status = ($is_default == 1) ? 1 : $requestStatus;
                $language->save();
            }

            if ($request->system_type == Language::$systemTypeAdminPanel && $code) {
                $this->writeLanguageFile($code, $request->json_data);
            }

            return CommonHelper::responseSuccess('language_updated_successfully');
        } catch (\Exception $e) {
            return CommonHelper::responseException($e);
        }
    }
    
    public function delete(Request $request){
        if(isset($request->id)){
            $language = Language::find($request->id);
    
            if ($language) {
                try {
                    $supportedLanguageId = $language->supported_language_id;

                    // Block deletion if this language is the default
                    $isDefault = Language::where('supported_language_id', $supportedLanguageId)
                                        ->where('is_default', 1)
                                        ->exists();
                    if ($isDefault) {
                        return CommonHelper::responseError(__('cannot_delete_default_language_set_other_language_as_default_and_fill_data_for_it'));
                    }

                    $totalLanguagesCount = Language::count();
                    
                    $languagesToDeleteCount = Language::where('supported_language_id', $supportedLanguageId)->count();
                    
                    if ($totalLanguagesCount <= $languagesToDeleteCount) {
                        return CommonHelper::responseError('cannot_delete_last_language_at_least_one_language_must_exist');
                    }
                    
                    $supportedLanguage = SupportedLanguage::find($supportedLanguageId);
                    $code = $supportedLanguage ? $supportedLanguage->code : null;
                    
                    Language::where('supported_language_id', $supportedLanguageId)->delete();
                    
                    if ($code && $code !== 'en' && preg_match('/^[A-Za-z0-9_-]{1,20}$/', $code)) { // en.json is the base every language starts from
                        $filePath = resource_path("lang/$code.json");
                        if (file_exists($filePath)) {
                            unlink($filePath);
                        }
                        // Everything else kept for this language: Laravel's message folder (lang/{code}/) and the
                        // cached panel copy served by /js/lang.
                        if (preg_match('/^[A-Za-z0-9_-]+$/', $code) && is_dir(resource_path("lang/$code"))) {
                            \Illuminate\Support\Facades\File::deleteDirectory(resource_path("lang/$code"));
                        }
                        \Illuminate\Support\Facades\Cache::forget('lang.js.' . $code);

                        // Session::get('lang')/'app_locale' can be left pointing at this code
                        // (whoever's browser has it active right now) - with its json file gone,
                        // the next request trying to load it (welcome.blade.php) hard-crashes.
                        // Reset to the admin panel's default language instead.
                        if (Session::get('lang') === $code || Session::get('app_locale') === $code) {
                            $defaultLanguage = Language::where('system_type', Language::$systemTypeAdminPanel)
                                ->where('is_default', 1)
                                ->first();
                            $defaultCode = $defaultLanguage
                                ? optional(SupportedLanguage::find($defaultLanguage->supported_language_id))->code
                                : null;
                            Session::put('lang', $defaultCode ?: 'en');
                            Session::put('app_locale', $defaultCode ?: 'en');
                        }
                    }

                    return CommonHelper::responseSuccess('language_deleted_successfully');
                } catch (\Exception $e) {
                    return CommonHelper::responseError('error_deleting_language' . ": " . $e->getMessage());
                }
            } else {
                return CommonHelper::responseError('language_not_found');
            }
        }
    }

    public function getActiveLanguages(Request $request)
    {
        $languages = DB::table('languages as l')
            ->select(
                'l.id',
                'l.is_default',
                's.name',
                's.code'
            )
            ->join('supported_languages as s', 'l.supported_language_id', '=', 's.id')
            ->where('l.system_type', '=', 4)
            ->where('l.status', '=', 1)
            ->orderByRaw('l.is_default DESC, s.name ASC')
            ->get();

        if ($languages->isEmpty()) {
            return CommonHelper::responseError('no_languages_found');
        }

        $languages = $languages->map(function ($lang) {
            $lang->is_default = (int) $lang->is_default;
            return $lang;
        });

        return CommonHelper::responseWithData($languages);
    }

}
