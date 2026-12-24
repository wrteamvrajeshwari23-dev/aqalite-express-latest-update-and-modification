<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\Email;
use App\Models\EmailTemplate;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class EmailsApiController extends Controller
{
    public function index()
    {
        $emailsQuery = Email::orderBy('id', 'DESC');
        // Optional ?search= (Send Email list): title, message, type.
        $search = trim((string) request()->input('search', ''));
        if ($search !== '') {
            $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $search) . '%';
            $emailsQuery->where(fn ($q) => $q->where('title', 'like', $like)->orWhere('message', 'like', $like)
                ->orWhere('type', 'like', $like)->when(ctype_digit($search), fn ($w) => $w->orWhere('id', (int) $search)));
        }
        $total = null;
        if (request()->has('limit')) {
            $total = (clone $emailsQuery)->count();
            $emailsQuery->forPage(max(1, (int) request()->input('page', 1)), max(1, (int) request()->input('limit')));
        }
        $emails = $emailsQuery->get();
        // Not every customer: only the customers the listed emails were sent to (their names for the Send Again form).
        // The picker in the form searches the customers API itself when it is shown.
        $userIds = $emails->where('type', 'user')->pluck('type_id')
            ->flatMap(fn ($ids) => array_filter(array_map('intval', explode(',', (string) $ids))))->unique()->values()->all();
        $users = $userIds ? User::whereIn('id', $userIds)->select('id', 'name')->get()->each->setAppends([])->toArray() : [];
        $email_templates = EmailTemplate::orderBy('id', 'DESC')->get();
        $data = array(
            "users" => $users,
            "emails" => $emails,
            "email_templates" => $email_templates
        );
        return CommonHelper::responseWithData($data, $total);
    }

    public function save(Request $request)
    {
        // Form data can carry the literal text "undefined"/"null" for optional fields; treat it as empty (ADMIN-102).
        foreach (['type_link', 'type_ids', 'type_id'] as $optional) {
            if ($request->has($optional) && in_array(strtolower(trim((string) $request->input($optional))), ['undefined', 'null'], true)) {
                $request->merge([$optional => null]);
            }
        }
        $validator = Validator::make($request->all(), [
            'type' => 'required|string|max:50',
            'type_id' => 'required_if:type,user',
            'title' => 'required|string|max:255',
            'message' => 'required|string|max:10000',
            'image' => ['required_if:include_image,true', 'nullable', 'mimes:jpeg,jpg,png,gif,webp,pdf'],
            'include_header_footer' => 'nullable|in:true,false,1,0',
        ]);
        $validator->setCustomMessages([
            'type_id.required_if' => __('the_attribute_field_is_required_when_the_type_is_category_product'),

        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }
        // "Selected customers" with nobody selected must not fall through to mailing every customer.
        if ($request->type == 'user' && count(array_filter(array_map('intval', explode(',', (string) $request->type_ids)))) === 0) {
            return CommonHelper::responseError('select_at_least_one_customer');
        }
        $email = new Email();
        $email->type = $request->type;
        $email->type_id = $request->type_ids ?? '';
        $email->title = $request->title;
        $email->message = $request->message;
        $image = '';
        if ($request->include_image == 'true' && $request->hasFile('image')) {
            $file = $request->file('image');
            $fileName = \App\Helpers\SafeUpload::imageName($file);
            $image = \App\Helpers\MediaStorage::disk()->putFileAs('emails', $file, $fileName);
        }
        $email->image = $image;
        $email->save();

        $userIds = ($request->type == 'user' && $request->type_ids != null)
            ? array_values(array_filter(array_map('intval', explode(',', (string) $request->type_ids))))
            : null;

        // The store's default header (logo, name) and footer (address, support e-mail and phone, copyright) are added
        // unless the admin switched them off for this mail. Older apps that do not send the field keep them.
        $withLayout = !in_array((string) $request->input('include_header_footer', 'true'), ['false', '0'], true);

        // Sending runs in the background (SendBulkEmailJob, 200 customers at a time): mailing every customer one by one
        // inside this request used to keep the admin waiting and time out on larger stores.
        \App\Support\Background::job(new \App\Jobs\SendBulkEmailJob($userIds, (string) $request->title, (string) $request->message, (string) $image, $withLayout), \App\Support\Background::MAIL);

        return CommonHelper::responseSuccess('email_saved_successfully');
    }

    public function delete(Request $request)
    {
        if (isset($request->id)) {
            $email = Email::find($request->id);
            if ($email) {
                // Its attachment (image or PDF) and images uploaded into the message go too (server, external
                // storage, Media library), unless another email or record still uses the same file.
                $files = \App\Services\BlogDeletionService::embeddedPaths((string) $email->message);
                $image = trim((string) $email->image);
                if ($image !== '' && !preg_match('#^https?://#i', $image)) {
                    $files[] = ltrim($image, '/');
                }
                $files = array_values(array_unique($files));
                $email->delete();
                if ($files) {
                    $files = array_values(array_diff($files, \App\Services\MediaUsageService::stillUsed($files, ['emails' => ['id', [$email->id]]])));
                    \App\Services\ProductDeletionService::deleteFiles($files);
                }
                return CommonHelper::responseSuccess('email_deleted_successfully');
            } else {
                return CommonHelper::responseSuccess('email_already_deleted');
            }
        }
    }
}
