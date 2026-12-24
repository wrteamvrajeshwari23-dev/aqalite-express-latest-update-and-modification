<?php

namespace App\Http\Controllers\API\Customer;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\Cart;
use App\Models\DeliveryBoyNotification;
use App\Models\Favorite;
use App\Models\OrderItem;
use App\Models\Pincode;
use App\Models\Product;
use App\Models\RecentlyVisitedProduct;
use App\Models\Tax;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class SectionsApiController extends Controller
{

    public function getDeliveryBoyNotifications(Request $request)
    {
        // Rider notices are not for customers and nothing in the application writes this table any more: the route stays
        // (older apps still call it) but answers an empty list instead of every row.
        return CommonHelper::responseWithData(['status' => 1, 'total' => 0, 'data' => []]);

        $limit = min(max((int) ($request->limit ?? 10), 1), 100);
        $offset = max((int) ($request->offset ?? 0), 0);
        $sort = in_array($request->sort, ['id', 'title', 'date_created'], true) ? $request->sort : 'id';
        $order = strtolower((string) $request->order) === 'asc' ? 'asc' : 'desc';
        $where = '';
        $whereBindings = [];
        if (isset($request->search) && $request->search != '') {
            $search = $request->search;
            $like = '%' . $search . '%';
            $where = " (`id` like ? OR `title` like ? OR `message` like ? OR `date_created` like ?) ";
            $whereBindings = [$like, $like, $like, $like];
        }

        $totalSql = DeliveryBoyNotification::select(DB::raw(" COUNT(`id`) as total"));
        if ($where != "") {
            $totalSql = $totalSql->whereRaw($where, $whereBindings);
        }
        $totalSql = $totalSql->first();
        $total = $totalSql->total;


        $sql = DeliveryBoyNotification::select("*");
        if ($where != "") {
            $sql = $sql->whereRaw($where, $whereBindings);
        }
        $notifications = $sql->orderBy($sort, $order)->skip($offset)->take($limit)->get();

        if (!empty($notifications)) {
            $response = array();
            $response['status'] = 1;
            $response['total'] = $total;
            $rows = array();
            $tempRow = array();
            foreach ($notifications as $row) {
                $tempRow['id'] = $row->id;
                $tempRow['name'] = $row->title;
                $tempRow['subtitle'] = $row->message;
                $tempRow['type'] = $row->type;
                $tempRow['type_id'] = $row->type_id;
                $tempRow['image_url'] = $row->image_url;
                $rows[] = $tempRow;
            }
            $response['data'] = $rows;
        } else {
            $response['status'] = 0;
            $response['message'] = "Data not found!";
        }
        return CommonHelper::responseWithData($response);
    }

    public function addRecentlyVisitedProduct(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'product_id' => 'required|exists:products,id',
        ], [
            'product_id.required' => __('the_product_id_field_is_required'),
            'product_id.exists' => __('the_selected_product_does_not_exist'),
        ]);

        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        $user = $request->user('api-customers');
        if (!$user) {
            return CommonHelper::responseError('user_authentication_required');
        }

        $user_id = $user->id;
        $product_id = $request->product_id;

        try {
            RecentlyVisitedProduct::updateOrCreate(
                [
                    'user_id' => $user_id,
                    'product_id' => $product_id
                ],
                [
                    'visited_at' => now()
                ]
            );

            // Keep only the 10 most recent entries, delete older ones
            $idsToKeep = RecentlyVisitedProduct::where('user_id', $user_id)
                ->orderBy('visited_at', 'desc')
                ->orderBy('created_at', 'desc')
                ->limit(10)
                ->pluck('id');

            // Delete all entries for this user that are NOT in the top 10
            if ($idsToKeep->count() > 0) {
                RecentlyVisitedProduct::where('user_id', $user_id)
                    ->whereNotIn('id', $idsToKeep)
                    ->delete();
            }

            return CommonHelper::responseSuccess('recently_visited_product_tracked_successfully');
        } catch (\Exception $e) {
            return CommonHelper::responseException($e, "Failed to track recently visited product");
        }
    }
}
