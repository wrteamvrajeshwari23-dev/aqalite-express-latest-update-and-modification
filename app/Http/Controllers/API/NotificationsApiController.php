<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Helpers\FirebaseHelper;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Models\Seller;
use App\Models\DeliveryBoy;
use App\Models\Notification;
use App\Models\User;
use App\Models\UserToken;
use App\Models\AdminToken;
use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
class NotificationsApiController extends Controller
{
    public function index()
    {
        $sellers = Seller::where('status', 1)->select('id', 'name', 'store_name')->orderBy('id', 'DESC')->get()->makeHidden(['translations', 'categories'])->toArray();
        $delivery_boys = DeliveryBoy::where('status', 1)->select('id', 'name')->orderBy('id', 'DESC')->get()->makeHidden('translations')->toArray();
        $categories = Category::where('status', 1)
            ->select('id', 'name') // Only select specific columns
            ->orderBy('id', 'DESC')
            ->get()
            ->makeHidden(['translations', 'image_url', 'has_child', 'has_active_child'])
            ->toArray();
        $products = Product::where('status', 1)->where('is_approved', 1)->select('id', 'name')->orderBy('id', 'DESC')->get();
        // One query each for all products' names and fallback images, instead of two per product (RequestMemo).
        Product::primeTranslations($products->pluck('id')->all());
        Product::primeFirstImages($products->pluck('id')->all());
        $products = $products->makeHidden('translations')->toArray();
        $notificationsQuery = Notification::orderBy('id', 'DESC');
        // Search (all pages), as the table shows it: id, title, message, link, sent date, the type as written ("Customer" for the
        // stored "user") and the target's name (customer, seller / store, delivery boy, category, product), not only the stored id.
        if (trim((string) request()->input('search')) !== '') {
            $term = trim((string) request()->input('search'));
            $like = '%' . addcslashes($term, '\\%_') . '%';
            $customerShown = mb_strpos(mb_strtolower(__('customer')), mb_strtolower($term)) !== false;
            $targets = ['user' => ['users', ['name', 'mobile', 'email']], 'seller' => ['sellers', ['name', 'store_name']], 'store' => ['sellers', ['name', 'store_name']],
                'delivery_boy' => ['delivery_boys', ['name', 'mobile']], 'category' => ['categories', ['name']], 'product' => ['products', ['name']]];
            $notificationsQuery->where(function ($w) use ($like, $targets, $customerShown) {
                $w->where('id', 'like', $like)->orWhere('title', 'like', $like)->orWhere('message', 'like', $like)
                    ->orWhere('type', 'like', $like)->orWhere('type_link', 'like', $like);
                \App\Helpers\CommonHelper::orWhereDateLike($w, 'date_sent', $like);
                if ($customerShown) {
                    $w->orWhere('type', 'user');
                }
                foreach ($targets as $type => [$table, $columns]) {
                    // type_id holds one id, or a comma separated list for customers / sellers / delivery boys
                    $w->orWhere(function ($t) use ($type, $table, $columns, $like) {
                        $t->where('type', $type)->whereExists(function ($e) use ($table, $columns, $like) {
                            $e->select(\Illuminate\Support\Facades\DB::raw(1))->from($table)
                                ->whereRaw("FIND_IN_SET({$table}.id, REPLACE(notifications.type_id, ' ', ''))")
                                ->where(function ($n) use ($columns, $like) {
                                    foreach ($columns as $c) {
                                        $n->orWhere($c, 'like', $like);
                                    }
                                });
                        });
                    });
                }
            });
        }
        // Server-side pagination: only when the caller sends `limit`
        $total = null;
        if (request()->has('limit')) {
            $total = (clone $notificationsQuery)->reorder()->count();
            $notificationsQuery->forPage(max(1, (int) request()->input('page', 1)), max(1, (int) request()->input('limit')));
        }
        $notifications = $notificationsQuery->get();
        // Not every customer: only the customers the listed notifications were sent to (their names for the list and the Send
        // Again form). The picker in the form searches the customers API itself when it is shown.
        $userIds = $notifications->where('type', 'user')->pluck('type_id')
            ->flatMap(fn ($ids) => array_filter(array_map('intval', explode(',', (string) $ids))))->unique()->values()->all();
        $users = $userIds ? User::whereIn('id', $userIds)->select('id', 'name')->get()->makeHidden('translations')->toArray() : [];
        $data = array(
            "users" => $users,
            "delivery_boys" => $delivery_boys,
            "sellers" => $sellers,
            "categories" => $categories,
            "products" => $products,
            "notifications" => $notifications
        );
        return CommonHelper::responseWithData($data, $total);
    }

    public function save(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'type' => 'required|string|max:50',
            'type_id' => 'required_if:type,category,product,store,user,seller,delivery_boy|numeric',
            'title' => 'required|string|max:255',
            'message' => 'required|string|max:10000',
            'image' => ['required_if:include_image,true', 'nullable', 'mimes:jpeg,jpg,png,gif,webp'],
            'type_link' => 'required_if:type,==,url|nullable|url:http,https',
        ]);
        $validator->setCustomMessages([
            'type_id.required_if' => __('the_attribute_field_is_required_when_the_type_is_category_product'),
            'type_id.numeric' => __('please_select_category_or_product'),

        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        if ($request->type == "user" || $request->type == "seller" || $request->type == "delivery_boy") {
            $type_ids = explode(',', $request->type_ids);
            // One upload shared by every recipient's row (it was stored again for each recipient). Delete keeps the
            // file while another notification still points at it.
            $sharedImage = '';
            if ($request->include_image == 'true' && $request->hasFile('image')) {
                $file = $request->file('image');
                $fileName = \App\Helpers\SafeUpload::imageName($file);
                $sharedImage = \App\Helpers\MediaStorage::disk()->putFileAs('notifications', $file, $fileName);
            }
            foreach ($type_ids as $key => $type_id) {
                $notification = new Notification();
                $notification->type = $request->type;
                $notification->type_id = $type_id;
                $notification->type_link = $request->type_link ?? "";
                $notification->title = $request->title;
                $notification->message = $request->message;
                $image = $sharedImage;
                $notification->image = $image;
                $notification->date_sent = now();
                $notification->save();
            }
        } else {
            $notification = new Notification();
            $notification->type = $request->type;
            $notification->type_id = $request->type_id;
            $notification->type_link = $request->type_link ?? "";
            $notification->title = $request->title;
            $notification->message = $request->message;
            $image = '';
            if ($request->include_image == 'true' && $request->hasFile('image')) {
                $file = $request->file('image');
                $fileName = \App\Helpers\SafeUpload::imageName($file);
                $image = \App\Helpers\MediaStorage::disk()->putFileAs('notifications', $file, $fileName);
            }
            $notification->image = $image;
            $notification->date_sent = now();
            $notification->save();
        }

        $pushNotification = CommonHelper::getPushObject($request, $image ?? '');

        // Which devices: customers use UserToken, sellers / delivery boys use AdminToken. Only the query is built here;
        // the sending runs in the background (SendBulkPushJob, 500 tokens at a time), so a large audience no longer
        // keeps the admin waiting or times the request out.
        $target = null;
        if ($request->type === 'user') {
            $target = [UserToken::class, 'customer', isset($type_ids) && count(array_filter($type_ids)) > 0 ? array_values(array_map('intval', array_filter($type_ids))) : null];
        } elseif ($request->type === 'seller' && isset($type_ids) && count($type_ids) > 0) {
            $target = [AdminToken::class, Role::$roleNameSeller, Seller::whereIn('id', $type_ids)->pluck('admin_id')->filter()->unique()->map(fn ($v) => (int) $v)->values()->all()];
        } elseif ($request->type === 'delivery_boy' && isset($type_ids) && count($type_ids) > 0) {
            $target = [AdminToken::class, Role::$roleNameDeliveryBoy, DeliveryBoy::whereIn('id', $type_ids)->pluck('admin_id')->filter()->unique()->map(fn ($v) => (int) $v)->values()->all()];
        } elseif (in_array($request->type, ['default', 'category', 'product', 'store', 'url'])) {
            $target = [UserToken::class, 'customer', null]; // broadcast to all customers
        }

        if (!$target || !\App\Jobs\SendBulkPushJob::query(...$target)->exists()) {
            $notification = ['status' => 0, 'message' => "No FCM tokens found for the selected " . $request->type . "(s). They may not have logged in from the app yet."];
            return CommonHelper::responseSuccessWithData("notification_saved_successfully", $notification);
        }
        \App\Support\Background::job(new \App\Jobs\SendBulkPushJob($target[0], $target[1], $target[2], $pushNotification['fcmMsg'], $pushNotification['notification']), \App\Support\Background::NOTIFICATIONS);
        return CommonHelper::responseSuccess('notification_saved_successfully');
    }

    public function delete(Request $request)
    {
        if (isset($request->id)) {
            $notification = Notification::find($request->id);
            if ($notification) {
                $image = trim((string) $notification->image);
                $notification->delete();
                // Its uploaded image goes too (server, external storage, Media library), unless another notification
                // still points at the same file.
                if ($image !== '' && !preg_match('#^https?://#i', $image)
                    && !Notification::where('image', $image)->exists()) {
                    \App\Services\ProductDeletionService::deleteFiles([$image]);
                }
                return CommonHelper::responseSuccess('notification_deleted_successfully');
            } else {
                return CommonHelper::responseSuccess('notification_already_deleted');
            }
        }
    }
}
