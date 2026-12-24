<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
class FirebaseApiController extends Controller
{
    public function index()
    {
        // The service-account JSON holds a private key: never send it back. The panel only needs to know a file exists.
        $firebase = CommonHelper::getFirebaseKeys()->reject(fn ($s) => $s->variable === 'jsonFile')->values();

        $filePath = base_path('config/firebase.json');
        $fileExists = file_exists($filePath);
        $firebase[] = [
            'variable' => 'file_exists',
            'value' => $fileExists ? '1' : '0'
        ];

        return CommonHelper::responseWithData($firebase);
    }

    public function save(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'firebase_apiKey' => 'required',
            'authDomain' => 'required',
            'projectId' => 'required',
            'storageBucket' => 'required',
            'messagingSenderId' => 'required',
            'appId' => 'required',
            'measurementId' => 'required',
            'jsonFile' => $request->hasFile('jsonFile') ? 'mimes:json' : '',
        ]);
        if ($validator->fails()) {

            return CommonHelper::responseError($validator->errors()->first());
        }

        if ($request->hasFile('jsonFile')) {
            $file = $request->file('jsonFile');
            if ($file == false) {
                return CommonHelper::responseError('error_in_opening_file');
            }
            $fileName = $file->getRealPath();
            $data = file_get_contents($fileName);
            $value = json_decode($data, true);
            // Must be a service account of the configured Firebase project, not any JSON.
            $savedProject = trim((string) (Setting::get_value('projectId') ?? ''));
            $expectedProject = $savedProject !== '' ? $savedProject : trim((string) $request->projectId);
            if (!is_array($value)
                || ($value['type'] ?? '') !== 'service_account'
                || empty($value['private_key']) || empty($value['client_email'])
                || ($value['project_id'] ?? '') !== $expectedProject) {
                return CommonHelper::responseError(__('upload_the_service_account_json_of_your_firebase_project', ['project' => $expectedProject]));
            }
            $jsonFileValue = json_encode($value);
            file_put_contents(base_path('config/firebase.json'), $jsonFileValue);
        }

        // Only the known Firebase settings are written (the old loop stored every posted key), and the service-account
        // JSON lives in config/firebase.json only, not in the settings table.
        $allowedKeys = ['firebase_apiKey', 'authDomain', 'databaseURL', 'projectId', 'storageBucket', 'messagingSenderId', 'appId', 'measurementId'];
        Setting::where('variable', 'jsonFile')->update(['value' => '']);
        foreach ($request->only($allowedKeys) as $key => $value) {
            $value = $value ?? " ";
            $setting = Setting::where('variable', $key)->first();
            if ($setting) {
                $setting->variable = $key;
                $setting->value = $key == 'jsonFile' ? '' : $value;
                $setting->save();
            } else {
                $setting = new Setting();
                $setting->variable = $key;
                $setting->value = $key == 'jsonFile' ? '' : $value;
                $setting->save();
            }
        }
        return CommonHelper::responseSuccess('firebase_settings_saved_successfully');
    }

    public function firebaseMessagingJsCode()
    {

        // Values are spliced into JavaScript: keep only characters a Firebase key / id can hold, then emit a JS string.
        $clean = fn ($v) => json_encode(preg_replace('/[^A-Za-z0-9_:.\-]/', '', (string) $v), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT);
        $apiKey = $clean(\App\Models\Setting::get_value('firebase_apiKey') ?? "");
        $projectId = $clean(\App\Models\Setting::get_value('projectId') ?? "");
        $messagingSenderId = $clean(\App\Models\Setting::get_value('messagingSenderId') ?? "");
        $appId = $clean(\App\Models\Setting::get_value('appId') ?? "");

        $jsCode = 'importScripts("https://www.gstatic.com/firebasejs/13.1.0/firebase-app-compat.js");
             importScripts("https://www.gstatic.com/firebasejs/13.1.0/firebase-messaging-compat.js");
                firebase.initializeApp({
                    apiKey: ' . $apiKey . ',
                    projectId: ' . $projectId . ',
                    messagingSenderId: ' . $messagingSenderId . ',
                    appId: ' . $appId . ',
                });
            const messaging = firebase.messaging();
            messaging.onBackgroundMessage(function (payload) {
                const notification = payload.data;
                const title = notification.title;
                const options = {
                    body: notification.body,
                    icon: notification.icon,
                };
                return self.registration.showNotification(title, options);
                //return self.registration.showNotification(title,{body,icon});
            });';
        return response($jsCode, 200)->header('Content-Type', 'application/javascript; charset=utf-8');
    }
}
