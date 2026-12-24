<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\ProductRating;
use App\Models\RatingImages;
use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Admin moderation of product ratings (Product Ratings page): hide / show (product_ratings.status 0 / 1) and delete.
 * A hidden rating (status 0) is left out of the customer product rating list for everyone but its author (that list
 * already reads status = 1); the product average and star counts still include it. Admin logins with the
 * product_ratings permission only: sellers, seller users and delivery boys are refused.
 */
class ProductRatingAdminApiController extends Controller
{
    private function denied(): ?\Illuminate\Http\JsonResponse
    {
        $admin = auth()->user();
        if (!$admin || in_array((int) ($admin->role_id ?? 0), [Role::$roleSeller, Role::$roleDeliveryBoy], true)) {
            return CommonHelper::responseError('unauthorized');
        }
        if ((int) $admin->role_id !== Role::$roleSuperAdmin
            && !in_array('product_ratings', (array) $admin->allPermissions, true)) {
            return CommonHelper::responseError('unauthorized');
        }
        return null;
    }

    /** POST products/ratings/visibility {id, hidden: 1|0} */
    public function visibility(Request $request)
    {
        if ($deny = $this->denied()) return $deny;
        $id = (int) $request->input('id');
        $rating = $id > 0 ? ProductRating::query()->find($id) : null;
        if (!$rating) {
            return CommonHelper::responseError('product_rating_not_found');
        }
        $rating->status = $request->boolean('hidden') ? 0 : 1;
        $rating->save();
        return CommonHelper::responseSuccess($rating->status ? 'rating_shown_successfully' : 'rating_hidden_successfully');
    }

    /** POST products/ratings/delete {id}: the rating and its photos (files too). */
    public function delete(Request $request)
    {
        if ($deny = $this->denied()) return $deny;
        $id = (int) $request->input('id');
        $rating = $id > 0 ? ProductRating::query()->find($id) : null;
        if (!$rating) {
            return CommonHelper::responseError('product_rating_not_found');
        }
        $images = RatingImages::where('product_rating_id', $rating->id)->pluck('image')->filter()->values()->all();
        DB::transaction(function () use ($rating) {
            RatingImages::where('product_rating_id', $rating->id)->delete();
            $rating->delete();
        });
        if ($images) {
            try {
                \App\Helpers\MediaStorage::delete($images);
            } catch (\Throwable $e) {
                Log::warning('Rating image files not deleted: ' . $e->getMessage());
            }
        }
        return CommonHelper::responseSuccess('rating_deleted_successfully');
    }
}
