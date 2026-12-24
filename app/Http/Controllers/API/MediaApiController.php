<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\Favorite;
use App\Models\Media;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class MediaApiController extends Controller
{
    /** Logged-in seller id, or null for admin users. */
    private function currentSellerId(): ?int
    {
        $user = auth()->user();
        if (!$user || (int) $user->role_id !== \App\Models\Role::$roleSeller) {
            return null;
        }
        return (int) (optional($user->seller)->id ?? 0) ?: -1; // -1: seller login without a seller row sees nothing
    }

    public function index()
    {
        $limit = (int) request()->get('per_page', 10);
        $page = max((int) request()->get('page', 1), 1);
        $offset = ($page - 1) * $limit;
        $filter = request()->get('filter', '');

        $query = Media::select("media.*", "sellers.name as seller_name")
            ->leftJoin('sellers', 'media.seller_id', '=', 'sellers.id')
            ->orderBy('media.id', 'DESC');
        // Sellers only see their own uploads.
        if ($sellerId = $this->currentSellerId()) {
            $query->where('media.seller_id', $sellerId);
        }

        if ($filter) {
            $query->where('media.name', 'like', "%{$filter}%");
        }

        $total = $query->count();
        $media = $query->skip($offset)->take($limit)->get();

        return CommonHelper::responseWithData($media, $total);
    }
    public function save(Request $request)
    {
        if ($request->hasFile('files')) {
            // The library holds images only (same list as the upload box); anything else was stored as-is.
            $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
                // The panel sends at most 10 files per request (upload queue) and images up to 2 MB.
                'files' => 'array|max:10',
                'files.*' => 'file|mimes:jpeg,jpg,png,gif,webp|max:2048',
            ]);
            if ($validator->fails()) {
                return CommonHelper::responseError($validator->errors()->first());
            }
            $files = $request->file('files');
            foreach ($files as $key => $file) {
                // Name and extension come from what the file really is, not from what the client called it.
                $extension = strtolower((string) ($file->guessExtension() ?: 'jpg'));
                $baseName = trim(preg_replace('/[^a-z0-9_-]+/', '-', strtolower(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME))), '-') ?: 'image';
                $fileName = $baseName . '.' . $extension;
                $type = $file->getMimeType() ?: $file->getClientMimeType();
                $size = $file->getSize();
                $precision = 2;
                $base = log($size, 1024);
                $suffixes = array('', 'KB', 'MB', 'GB', 'TB');
                $covertedSize = round(pow(1024, $base - floor($base)), $precision) . ' ' . $suffixes[floor($base)];
                $sub_directory = 'products/media/';
                $uploaedFileName = time() . '_' . bin2hex(random_bytes(3)) . '_' . $fileName; // two files of the same name in one second must not overwrite each other
                \App\Helpers\MediaStorage::disk()->putFileAs($sub_directory, $file, $uploaedFileName);
                $media = new Media();
                $media->name = $uploaedFileName;
                $media->extension = $extension;
                $media->type = $type;
                $media->sub_directory = $sub_directory;
                $media->size = $covertedSize;
                $media->seller_id = optional(auth()->user()->seller)->id ?? 0;
                $media->save();
            }
            return CommonHelper::responseSuccess('media_image_uploaded_successfully');
        }
    }
    public function delete(Request $request)
    {
        if (isset($request->id)) {
            $media = Media::find($request->id);
            $sellerId = $this->currentSellerId();
            if ($media && $sellerId && (int) $media->seller_id !== $sellerId) {
                return CommonHelper::responseError('not_authorized'); // sellers delete only their own files
            }
            if ($media) {
                @\App\Helpers\MediaStorage::delete($media->sub_directory . $media->name);
                $media->delete();
                return CommonHelper::responseSuccess('media_file_deleted_successfully');
            } else {
                return CommonHelper::responseSuccess('media_file_already_deleted');
            }
        }
    }

    public function multipleDelete(Request $request)
    {
        if (isset($request->ids)) {
            $ids = explode(',', $request->ids);

            $mediaFiles = Media::whereIn('id', $ids)
                ->when($this->currentSellerId(), fn ($q, $sellerId) => $q->where('seller_id', $sellerId)) // sellers: own files only
                ->get();
            foreach ($mediaFiles as $media) {
                @\App\Helpers\MediaStorage::delete($media->sub_directory . $media->name);
                $media->delete();
            }

            return CommonHelper::responseSuccess('selected_all_media_files_deleted_successfully');
        }
    }

    public function editorUpload(Request $request)
    {
        if ($request->hasFile('file')) {
            // Editor uploads are images only (file_picker_types: image).
            $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
                'file' => 'file|mimes:jpeg,jpg,png,gif,webp',
            ]);
            if ($validator->fails()) {
                return response()->json(['error' => $validator->errors()->first()], 400);
            }
            $file = $request->file('file');
            $extension = strtolower((string) ($file->guessExtension() ?: 'jpg'));
            $baseName = trim(preg_replace('/[^a-z0-9_-]+/', '-', strtolower(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME))), '-') ?: 'image';
            $uploaedFileName = time() . '_' . $baseName . '.' . $extension;
            $sub_directory = 'products/media/';
            \App\Helpers\MediaStorage::disk()->putFileAs($sub_directory, $file, $uploaedFileName);

            return response()->json([
                'location' => \App\Helpers\MediaStorage::url($sub_directory . $uploaedFileName)
            ]);
        }
        return response()->json(['error' => __('no_file_uploaded')], 400);
    }
}
