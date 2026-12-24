<?php

namespace App\Http\Controllers\API;
use App\Helpers\CommonHelper;
use Illuminate\Routing\Controller as BaseController;
use Illuminate\Http\Request;
use App\Models\SmsTemplate;
use Illuminate\Support\Facades\Validator;

class SmsTemplatesApiController extends BaseController
{
    public function index(Request $request)
    {
        $limit = min(max((int) $request->input('limit', 10), 1), 1000); // clamped: a caller cannot ask for every row // Default items per page
        $offset = (($request->input('offset', 0))-1)*$limit; // Default page
        $filter = $request->input('filter', ''); // Filter query
    
        // Fetch paginated data
        $sms_templates = SmsTemplate::orderBy('id', 'ASC');
        if ($filter) {
            $sms_templates = $sms_templates->where(function($query) use ($filter) {
                // The table has title, message and type (there is no "name" column: searching it made the query fail)
                $query->where('title', 'like', "%{$filter}%")
                    ->orWhere('message', 'like', "%{$filter}%")
                    ->orWhere('type', 'like', "%{$filter}%");
            });
        }

        $total = $sms_templates->count();
        if (isset($limit) && !is_null($limit)) {
            $sms_templates = $sms_templates->skip($offset)->take($limit)->get();
        } else {
            $sms_templates = $sms_templates->get();
        }
        $sms_templates = $sms_templates->map(function (SmsTemplate $st) {
            $row = $st->toArray();
            $row['placeholders'] = SmsTemplate::variablesFor((string) $st->type, (string) $st->message);
            $rawUpdatedAt = $st->getAttributes()['updated_at'] ?? null;
            if ($rawUpdatedAt !== null && $rawUpdatedAt !== '') {
                $row['updated_at'] = CommonHelper::formatDate($rawUpdatedAt);
            }
            return $row;
        });
        
        return CommonHelper::responseWithData($sms_templates, $total);
    }
    public function update(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'title' => 'required|string|max:255',
            'message' => 'required|string|max:10000',
            'gateway_template_ids' => 'nullable|array',
            'gateway_template_ids.*' => 'nullable|string|max:191',
        ]);

        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        if (isset($request->id)) {

            $sms_templates = SmsTemplate::find($request->id);
            $sms_templates->title = $request->title;
            $sms_templates->message = $request->message;
            // DLT / Flow template id per gateway (MSG91, Fast2SMS, 2Factor); unknown gateways are ignored.
            if ($request->has('gateway_template_ids') && \Illuminate\Support\Facades\Schema::hasColumn('sms_templates', 'gateway_template_ids')) {
                $ids = [];
                foreach (['msg91', 'fast2sms', 'twofactor'] as $gateway) {
                    $value = trim((string) ($request->input('gateway_template_ids')[$gateway] ?? ''));
                    if ($value !== '') {
                        $ids[$gateway] = $value;
                    }
                }
                $sms_templates->gateway_template_ids = $ids ?: null;
            }

            $sms_templates->save();

        }

        return CommonHelper::responseSuccess('sms_template_updated_successfully');
    }
 
}