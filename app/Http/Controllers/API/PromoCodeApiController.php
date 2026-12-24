<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\PromoCode;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
class PromoCodeApiController extends Controller
{
    public function index()
    {
        $search = request()->get('search');
        $promoQuery = PromoCode::with(['translations', 'users:users.id,users.name,users.email,users.mobile'])
            ->when($search, function ($query) use ($search) {
                if (is_numeric($search)) {
                    $query->where('id', $search);
                } elseif (strtolower($search) === 'active') {
                    $query->where('status', 1);
                } elseif (strtolower($search) === 'deactive' || strtolower($search) === 'inactive') {
                    $query->where('status', 0);
                } else {
                    $query->where(function ($q) use ($search) {
                        $q->where('promo_code', 'like', "%{$search}%")
                            ->orWhere('message', 'like', "%{$search}%");
                    });
                }
            })
            ->orderBy('id', 'DESC');
        $total = null;
        if (request()->has('limit')) {
            $total = (clone $promoQuery)->count();
            $promoQuery->forPage(max(1, (int) request()->input('page', 1)), max(1, (int) request()->input('limit')));
        }
        $promocode = $promoQuery
            ->get()
            ->map(function ($code) {
                // Convert promo code to array to ensure all data is included
                $codeArray = $code->toArray();

                // Hide the translations accessor that returns only current language
                $code->makeHidden(['translations']);
                // Add full translations array from relation
                if ($code->relationLoaded('translations')) {
                    $codeArray['translations'] = $code->getRelation('translations')->toArray();
                } else {
                    $codeArray['translations'] = [];
                }

                $codeArray['user_ids'] = $code->users->pluck('id')->values()->all();
                $codeArray['users'] = $code->users->map(fn($u) => [
                    'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'mobile' => $u->mobile,
                ])->values()->all();

                $raw = $code->getAttributes();
                foreach (['start_date', 'end_date'] as $field) {
                    if (!empty($raw[$field])) {
                        $codeArray[$field] = CommonHelper::formatDate($raw[$field]);
                    }
                }

                return $codeArray;
            })
            ->toArray();

        return CommonHelper::responseWithData($promocode, $total);
    }

    /**
     * A code may exist once per module: checkout finds a coupon by its code and takes the first match, so a second coupon with
     * the same code would never be used. Case does not matter (SAVE20 = save20). On edit the coupon itself is left out.
     */
    private function uniqueCode(Request $request): \Closure
    {
        return function ($attribute, $value, $fail) use ($request) {
            // Saving a coupon without changing its code is fine, so the two old duplicates can still be edited (or renamed).
            if ($request->filled('id') && strcasecmp((string) PromoCode::where('id', $request->input('id'))->value('promo_code'), trim((string) $value)) === 0) {
                return;
            }
            $exists = PromoCode::where('promo_code', trim((string) $value))
                ->when($request->filled('id'), fn ($q) => $q->where('id', '!=', $request->input('id')))
                ->exists();
            if ($exists) {
                $fail(__('promo_code_already_exists'));
            }
        };
    }

    public function save(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'promo_code' => ['required', $this->uniqueCode($request)],
            'message' => 'required|string|max:10000',
            'image' => 'nullable|file|image|mimes:jpg,jpeg,png,gif,webp|max:5120',
            'start_date' => 'required',
            'end_date' => 'required|date|after_or_equal:start_date',
            'user_limit_type' => 'required|in:limited,unlimited',
            // Only a limited code has a number of users; the forms send 0 for the others, which min:1 would refuse.
            'no_of_users' => 'exclude_unless:user_limit_type,limited|required|integer|min:1|max:100000000',
            'minimum_order_amount' => 'required|numeric|min:0|max:100000000',
            'discount_type' => 'required|in:percentage,amount',
            'benefit_type' => 'nullable|in:discount,cashback',
            // A percentage is 1 to 100; an amount is positive. (A negative or huge value raised or zeroed order totals.)
            'discount' => ['required', 'numeric', 'gt:0', 'max:100000000', function ($attribute, $value, $fail) use ($request) {
                if ($request->discount_type === 'percentage' && (float) $value > 100) {
                    $fail('The discount percentage cannot be more than 100.');
                }
            }],
            'max_discount_amount' => 'nullable|numeric|min:0|max:100000000',
            'no_of_repeat_usage' => 'nullable|integer|min:0|max:1000000',

            'repeat_usage' => 'required',
            'applicable_type' => 'nullable|in:all,specific',
            'user_ids' => 'required_if:applicable_type,specific',

        ]);

        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        $promocode = new PromoCode();
        $promocode->promo_code = $request->promo_code;
        $promocode->message = $request->message;
        $promocode->start_date = $request->start_date;
        $promocode->end_date = $request->end_date;
        $promocode->user_limit_type = $request->user_limit_type;
        $promocode->no_of_users = ($request->user_limit_type === 'limited') ? $request->no_of_users : 0;
        $promocode->minimum_order_amount = $request->minimum_order_amount;
        $promocode->discount = $request->discount;
        $promocode->discount_type = $request->discount_type;
        if (\Illuminate\Support\Facades\Schema::hasColumn('promo_codes', 'benefit_type')) {
            $promocode->benefit_type = $request->input('benefit_type') === 'cashback' ? 'cashback' : 'discount';
        }
        $promocode->max_discount_amount = $request->max_discount_amount ?? 0;
        $promocode->repeat_usage = $request->repeat_usage;
        // Form data arrives as strings ("1"), so a strict === 1 never matched and the limit was always saved as 0 (unlimited).
        $promocode->no_of_repeat_usage = ($request->repeat_usage == 1) ? (int) $request->no_of_repeat_usage : 0;
        $promocode->status = 1;
        $this->fillUserScope($promocode, $request);
        $image = '';
        if ($request->hasFile('image')) {
            $file = $request->file('image');
            $fileName = \App\Helpers\SafeUpload::imageName($file);
            $image = \App\Helpers\MediaStorage::disk()->putFileAs('promocode', $file, $fileName);
        }
        $promocode->image = $image;

        $promocode->save();
        $this->syncUsers($promocode, $request);

        // Save translations using HasTranslations trait
        if ($request->has('translations')) {
            $translations = $request->translations;

            // If translations is a JSON string, decode it
            if (is_string($translations)) {
                $translations = json_decode($translations, true);
            }

            // Multiple translations sent as array
            if (is_array($translations)) {
                foreach ($translations as $translation) {
                    if (isset($translation['language_id'])) {
                        $translationData = [
                            'message' => $translation['message'] ?? ''
                        ];
                        $promocode->saveTranslation($translation['language_id'], $translationData);
                    }
                }
            }
        }

        return CommonHelper::responseSuccess('promo_code_saved_successfully');
    }

    public function update(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'promo_code' => ['required', $this->uniqueCode($request)],
            'message' => 'required|string|max:10000',
            'image' => 'nullable|file|image|mimes:jpg,jpeg,png,gif,webp|max:5120',
            'start_date' => 'required',
            'end_date' => 'required|date|after_or_equal:start_date',
            'user_limit_type' => 'required|in:limited,unlimited',
            // Only a limited code has a number of users; the forms send 0 for the others, which min:1 would refuse.
            'no_of_users' => 'exclude_unless:user_limit_type,limited|required|integer|min:1|max:100000000',
            'minimum_order_amount' => 'required|numeric|min:0|max:100000000',
            'discount_type' => 'required|in:percentage,amount',
            'benefit_type' => 'nullable|in:discount,cashback',
            // A percentage is 1 to 100; an amount is positive. (A negative or huge value raised or zeroed order totals.)
            'discount' => ['required', 'numeric', 'gt:0', 'max:100000000', function ($attribute, $value, $fail) use ($request) {
                if ($request->discount_type === 'percentage' && (float) $value > 100) {
                    $fail('The discount percentage cannot be more than 100.');
                }
            }],
            'max_discount_amount' => 'nullable|numeric|min:0|max:100000000',
            'no_of_repeat_usage' => 'nullable|integer|min:0|max:1000000',

            'repeat_usage' => 'required',
            'applicable_type' => 'nullable|in:all,specific',
            'user_ids' => 'required_if:applicable_type,specific',
        ]);

        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        if (isset($request->id)) {
            $promocode = PromoCode::find($request->id);
            if (!$promocode) {
                return CommonHelper::responseError('promo_code_not_found');
            }
            $promocode->promo_code = $request->promo_code;
            $promocode->message = $request->message;
            $promocode->start_date = $request->start_date;
            $promocode->end_date = $request->end_date;
            $promocode->user_limit_type = $request->user_limit_type;
            $promocode->no_of_users = ($request->user_limit_type === 'limited') ? $request->no_of_users : 0;
            $promocode->minimum_order_amount = $request->minimum_order_amount;
            $promocode->discount = $request->discount;
            $promocode->discount_type = $request->discount_type;
        if (\Illuminate\Support\Facades\Schema::hasColumn('promo_codes', 'benefit_type')) {
            $promocode->benefit_type = $request->input('benefit_type') === 'cashback' ? 'cashback' : 'discount';
        }
            $promocode->max_discount_amount = $request->max_discount_amount ?? 0;
            $promocode->repeat_usage = $request->repeat_usage;
            if ($promocode->repeat_usage == 1) {
                $promocode->no_of_repeat_usage = $request->no_of_repeat_usage;
            } else {
                $promocode->no_of_repeat_usage = 0;
            }
            $promocode->status = $request->status;
            $this->fillUserScope($promocode, $request);
            $removedImage = '';
            if ($request->hasFile('image')) {
                $file = $request->file('image');
                $fileName = \App\Helpers\SafeUpload::imageName($file); // refuses a bad file before the old one is removed
                @\App\Helpers\MediaStorage::delete($promocode->image);
                $image = \App\Helpers\MediaStorage::disk()->putFileAs('promocode', $file, $fileName);
                $promocode->image = $image;
            } elseif ($request->boolean('remove_image')) {
                $removedImage = trim((string) $promocode->getRawOriginal('image'));
                $promocode->image = ''; // the column is not nullable
            }
            $promocode->save();
            $this->deleteUnusedImage($removedImage);
            $this->syncUsers($promocode, $request);

            // Save/update translations using HasTranslations trait
            if ($request->has('translations')) {
                $translations = $request->translations;

                // If translations is a JSON string, decode it
                if (is_string($translations)) {
                    $translations = json_decode($translations, true);
                }

                // Multiple translations sent as array
                if (is_array($translations)) {
                    foreach ($translations as $translation) {
                        if (isset($translation['language_id'])) {
                            $translationData = [
                                'message' => $translation['message'] ?? ''
                            ];
                            $promocode->saveTranslation($translation['language_id'], $translationData);
                        }
                    }
                }
            }
        }
        return CommonHelper::responseSuccess('promo_code_updated_successfully');
    }

    public function delete(Request $request)
    {

        if (isset($request->id)) {

            $promocode = PromoCode::find($request->id);
            if ($promocode) {
                $image = trim((string) $promocode->getRawOriginal('image'));
                $promocode->delete(); // translations cascade
                // Its image goes too (server, external storage, Media library) unless another promo code uses the file.
                $this->deleteUnusedImage($image);
                return CommonHelper::responseSuccess('promo_code_deleted_successfully');
            } else {
                return CommonHelper::responseSuccess('promo_code_already_deleted');
            }
        }
    }

    /** Deletes a promo code picture (server, external storage, Media library) unless another promo code uses the file. */
    private function deleteUnusedImage(string $image): void
    {
        if ($image !== '' && !preg_match('#^https?://#i', $image) && !PromoCode::where('image', $image)->exists()) {
            \App\Services\ProductDeletionService::deleteFiles([$image]);
        }
    }

    /** Normalise user_ids (array, JSON string or CSV) into a unique int list. */
    private function parseUserIds(Request $request): array
    {
        $ids = $request->input('user_ids', []);
        if (is_string($ids)) {
            $decoded = json_decode($ids, true);
            $ids = is_array($decoded) ? $decoded : array_filter(explode(',', $ids), 'strlen');
        }
        return array_values(array_unique(array_filter(array_map('intval', (array) $ids))));
    }

    private function fillUserScope(PromoCode $promocode, Request $request): void
    {
        $promocode->is_hidden = filter_var($request->input('is_hidden', false), FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
        $promocode->applicable_type = $request->input('applicable_type', 'all') === 'specific' ? 'specific' : 'all';
        if ($promocode->applicable_type === 'specific') {
            // The listed users are the audience; a separate first-N-users cap makes no sense.
            $promocode->user_limit_type = 'unlimited';
            $promocode->no_of_users = 0;
        }
    }

    private function syncUsers(PromoCode $promocode, Request $request): void
    {
        if ($promocode->applicable_type !== 'specific') {
            $promocode->users()->detach();
            return;
        }
        $ids = User::whereIn('id', $this->parseUserIds($request))->pluck('id')->all();
        $promocode->users()->sync($ids);
    }
}
