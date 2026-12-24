<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\SocialMedia;
use App\Models\Faq;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use App\Services\LanguageService;

class FaqsApiController extends Controller
{
  
    protected $languageService;

    public function __construct(LanguageService $languageService)
    {
        $this->languageService = $languageService;
    }

public function index()
{
          $request = request();
    $query = Faq::with('translations')->orderBy('id', 'DESC');

    // If ID passed → return single FAQ (for edit)
    if ($request->has('id')) {

        $faq = $query->where('id', $request->id)->first();

        if (!$faq) {
            return CommonHelper::responseError('faq_not_found');
        }

        return CommonHelper::responseWithData($faq);
    }

    // Otherwise return full listing (no duplication)
    $faqs = $query->get();

    // total = real row count (it defaulted to 1, so the pager read "1-1 of 1", ADMIN-131).
    return CommonHelper::responseWithData($faqs, $faqs->count());
}

public function save(Request $request)
{
    $defaultLanguage = $this->languageService->getDefaultLanguage();
    $isDefaultLanguage = ($request->language_id == $defaultLanguage->id);

    $rules = [
        'question' => 'required',
        'language_id' => 'required|exists:languages,id'
    ];

    $validator = Validator::make($request->all(), $rules);
    if ($validator->fails()) {
        return CommonHelper::responseError($validator->errors()->first());
    }

    $faq = null;
    if ($isDefaultLanguage) {

        $faq = new Faq();
        $faq->question = \App\Helpers\HtmlSanitizer::plainText($request->question);
        $faq->answer = \App\Helpers\HtmlSanitizer::clean((string) ($request->answer ?? ''));
        $faq->status = 1;
        $faq->save();

    } else {
        return CommonHelper::responseError(__('default_language_required_first'));
    }
    $translationData = [
        'question' => \App\Helpers\HtmlSanitizer::plainText($request->question),
        'answer'   => \App\Helpers\HtmlSanitizer::clean((string) ($request->answer ?? '')),
    ];

    $faq->saveTranslation($request->language_id, $translationData);

    return CommonHelper::responseWithData([
        'id' => $faq->id,
        'message' => __('faq_saved_successfully')
    ]);
}


public function update(Request $request)
{
    $validator = Validator::make($request->all(),[
        'id' => 'required|exists:faqs,id',
        'question' => 'required',
        'language_id' => 'required|exists:languages,id'
    ]);

    if ($validator->fails()) {
        return CommonHelper::responseError($validator->errors()->first());
    }

    $faq = Faq::find($request->id);
    $defaultLanguage = $this->languageService->getDefaultLanguage();

    // If default → update base table
    if ($request->language_id == $defaultLanguage->id) {
        $faq->question = \App\Helpers\HtmlSanitizer::plainText($request->question);
        $faq->answer   = \App\Helpers\HtmlSanitizer::clean((string) ($request->answer ?? ''));
        $faq->save();
    }

    // Save translation
    $faq->saveTranslation($request->language_id, [
        'question' => \App\Helpers\HtmlSanitizer::plainText($request->question),
        'answer'   => \App\Helpers\HtmlSanitizer::clean((string) ($request->answer ?? '')),
    ]);

    return CommonHelper::responseSuccess('faqs_updated_successfully');
}

    public function delete(Request $request){
        if(isset($request->id)){
            $faq = Faq::find($request->id);
            if($faq){
                $faq->delete();
                return CommonHelper::responseSuccess('faqs_deleted_successfully');
            }else{
                return CommonHelper::responseSuccess('faqs_already_deleted');
            }
        }
    }
}
