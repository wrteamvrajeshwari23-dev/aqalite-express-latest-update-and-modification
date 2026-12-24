<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Helpers\HomeLayoutResolver;
use App\Http\Controllers\Controller;
use App\Models\HomeLayoutTemplate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/** Saved section templates, kept per module. */
class HomeLayoutTemplateApiController extends Controller
{
    public function index()
    {
        return CommonHelper::responseWithData(HomeLayoutResolver::absolutizeImageUrls(HomeLayoutTemplate::orderByDesc('id')->get()->toArray()));
    }

    public function save(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:191',
            'section_type' => 'required|string|max:64',
            'section_json' => 'required',
            'description' => 'nullable|string|max:500',
            'icon' => 'nullable|string|max:32',
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }
        $json = $request->input('section_json');
        if (is_string($json)) {
            $json = json_decode($json, true);
        }
        if (!is_array($json)) {
            return CommonHelper::responseError('invalid_section_json');
        }
        $template = HomeLayoutTemplate::create([
            'module_id' => (int) ($request->header('X-Module-Id') ?: 1),
            'name' => $request->name,
            'description' => $request->description,
            'icon' => $request->icon,
            'section_type' => $request->section_type,
            'section_json' => HomeLayoutResolver::normalizeImagePaths($json),
            'created_by' => auth()->id(),
        ]);
        return CommonHelper::responseSuccessWithData('template_saved_successfully', $template);
    }

    public function delete(Request $request)
    {
        $template = HomeLayoutTemplate::find($request->id);
        if (!$template) {
            return CommonHelper::responseError('template_not_found');
        }
        // A saved section template keeps its own copies of builder image paths: remove the ones nothing else uses.
        $files = HomeLayoutApiController::builderFiles($template);
        $template->delete();
        HomeLayoutApiController::deleteUnusedBuilderFiles($files, ['home_layout_templates' => ['id', [$template->id]]]);
        return CommonHelper::responseSuccess('template_deleted_successfully');
    }
}
