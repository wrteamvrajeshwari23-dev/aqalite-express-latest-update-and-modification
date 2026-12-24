<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\SocialMedia;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class SocialMediaApiController extends Controller
{
    public function index(){
        $socialMediaQuery = SocialMedia::orderBy('id','DESC');
        // Optional ?search= (panel list): name or link.
        $search = trim((string) request()->input('search', ''));
        if ($search !== '') {
            $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $search) . '%';
            $socialMediaQuery->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('link', 'like', $like));
        }
        $total = null;
        if (request()->has('limit')) {
            $total = (clone $socialMediaQuery)->reorder()->count();
            $socialMediaQuery->forPage(max(1, (int) request()->input('page', 1)), max(1, (int) request()->input('limit')));
        }
        $socialMedia = $socialMediaQuery->get()->makeHidden(['image_url', 'image']);
        return CommonHelper::responseWithData($socialMedia, $total);
    }

    public function save(Request $request){

        $validator = Validator::make($request->all(),[
            'name' => 'required|string|max:255',
            'image' => 'required|file|mimes:jpeg,jpg,png,gif,webp,svg|max:2048',
            'link' => 'required|url:http,https'
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }
        $socialMedia = new SocialMedia();
        $socialMedia->name = $request->name;
        $socialMedia->link = $request->link;

        $file = $request->file('image');
        $fileName = \App\Helpers\SafeUpload::imageName($file);
        $socialMedia->image = \App\Helpers\MediaStorage::disk()->putFileAs('social_media', $file, $fileName);

        $socialMedia->save();
        return CommonHelper::responseSuccess(__('social_media_saved_successfully'));
    }

    public function update(Request $request){

        if (isset($request->id)) {
            $socialMedia = SocialMedia::find($request->id);
            if (!$socialMedia) {
                return CommonHelper::responseError(__('social_media_record_not_found'));
            }

            $validator = Validator::make($request->all(), [
                'name' => 'required|string|max:255',
                'image' => 'nullable|file|mimes:jpeg,jpg,png,gif,webp,svg|max:2048',
                'link' => 'required|url:http,https'
            ]);

            if ($validator->fails()) {
                return CommonHelper::responseError($validator->errors()->first());
            }

            $socialMedia->name = $request->name;
            $socialMedia->link = $request->link;

            if ($request->hasFile('image')) {
                if ($socialMedia->image) {
                    \App\Helpers\MediaStorage::delete($socialMedia->image);
                }
                $file = $request->file('image');
                $fileName = \App\Helpers\SafeUpload::imageName($file);
                $socialMedia->image = \App\Helpers\MediaStorage::disk()->putFileAs('social_media', $file, $fileName);
            }

            $socialMedia->save();

            return CommonHelper::responseSuccess(__('social_media_updated_successfully'));
        }

        return CommonHelper::responseError('id_is_required_for_updating_social_media');
    }

    public function delete(Request $request){
        if(isset($request->id)){
            $socialMedia = SocialMedia::find($request->id);
            if($socialMedia){
                if ($socialMedia->image) {
                    \App\Helpers\MediaStorage::delete($socialMedia->image);
                }
                $socialMedia->delete();
                return CommonHelper::responseSuccess(__('social_media_deleted_successfully'));
            }else{
                return CommonHelper::responseSuccess('social_media_already_deleted');
            }
        }
    }
}
