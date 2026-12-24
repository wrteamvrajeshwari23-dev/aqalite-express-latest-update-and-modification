<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\CustomField;
use App\Services\LanguageService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class CustomFieldApiController extends Controller
{
    protected $languageService;

    public function __construct(LanguageService $languageService)
    {
        $this->languageService = $languageService;
    }

    private function currentSellerId()
    {
        
        $user = auth('api')->user();

        // By role id (a role's name can be edited) and including seller staff, whose own role is custom: they are scoped to
        // their employer's records like the seller itself.
        if (!$user || !$user->seller
            || !((int) $user->role_id === \App\Models\Role::$roleSeller || (method_exists($user, 'isSellerUser') && $user->isSellerUser()))) {
            return null;
        }

        return $user->seller->id;
    }

    public function getDateFormat()
    {
        return CommonHelper::responseWithData(CommonHelper::getDateFormat());
    }

    public function getCustomFields(Request $request)
    {
        $module = $request->get('module');
        $sellerId = $this->currentSellerId();

        $query = CustomField::withAllTranslations();

        if (in_array($module, ['customer', 'delivery_boy'])) {
            $query->withoutGlobalScope('module');
        }

        if (!empty($module)) {
            $query->where('module', $module);
        }

        // Seller-created delivery_boy fields (seller_id set) apply only to that seller's own fleet;
        // admin/public forms see only the global ones (seller_id null).
        if ($module === 'delivery_boy') {
            $sellerId ? $query->where('seller_id', $sellerId) : $query->whereNull('seller_id');
        }

        if ($module === 'product') {
            $query->with('seller:id,name');

            if ($sellerId) {
                $query->where(function ($q) use ($sellerId) {
                    $q->where('seller_id', $sellerId)->orWhereNull('seller_id');
                });
            }
        }

        if ($request->boolean('active_only')) {
            $query->where('status', 1);
        }

        if ($filter = $request->get('filter')) {
            $query->where('name', 'like', "%{$filter}%");
        }

        $query->orderBy('sort_order', 'ASC')->orderBy('id', 'ASC');

        $total = $query->count();

        if ($request->filled('per_page')) {
            $limit = (int) $request->get('per_page', 10);
            $page = max((int) $request->get('page', 1), 1);
            $query->skip(($page - 1) * $limit)->take($limit);
        }

        $customFields = $query->get();

        if (in_array($module, ['product', 'delivery_boy'])) {
            $customFields->each(function ($field) use ($sellerId) {
                $field->is_mine = $sellerId && $field->seller_id == $sellerId;
            });
        }

        return CommonHelper::responseWithData($customFields, $total);
    }

    public function save(Request $request)
    {
        $defaultLanguage = $this->languageService->getDefaultLanguage();

        $validator = Validator::make($request->all(), [
            'module' => 'required|in:seller,delivery_boy,customer,product',
            'translations' => 'required|array',
            "translations.{$defaultLanguage->id}.name" => 'required|string',
            'type' => 'required|in:text,number,dropdown,file,textarea,date',
            "translations.{$defaultLanguage->id}.options" => 'required_if:type,dropdown',
        ]);

        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        $sellerId = $this->currentSellerId();
        if ($sellerId && !in_array($request->module, ['product', 'delivery_boy'])) {
            return CommonHelper::responseError('not_authorized');
        }

        $defaultData = $request->translations[$defaultLanguage->id];
        if ($request->type === 'dropdown' && !$this->parseOptions('dropdown', $defaultData['options'] ?? null)) {
            // Only blanks/commas: the dropdown would have had nothing to choose.
            return CommonHelper::responseError(__('validation.required', ['attribute' => 'options']));
        }

        $customField = DB::transaction(function () use ($request, $defaultLanguage, $defaultData, $sellerId) {
            $customField = new CustomField();
            $customField->module = $request->module;
            $customField->seller_id = $sellerId;
            if (in_array($request->module, ['customer', 'delivery_boy'])) {
                $customField->module_id = 1;
            }
            $customField->name = $defaultData['name'];
            $customField->type = $request->type;
            $customField->options = $this->parseOptions($request->type, $defaultData['options'] ?? null);
            $customField->is_required = $request->boolean('is_required');
            $customField->status = $request->has('status') ? $request->boolean('status') : true;
            $customField->sort_order = $request->sort_order ?? 0;
            $customField->save();

            foreach ($request->translations as $languageId => $data) {
                $customField->saveTranslation((int) $languageId, [
                    'name' => $data['name'] ?? '',
                    'options' => $this->parseOptions($request->type, $data['options'] ?? null),
                ]);
            }

            return $customField;
        });

        return CommonHelper::responseSuccessWithData('custom_field_saved_successfully', $customField);
    }

    public function update(Request $request)
    {
        $defaultLanguage = $this->languageService->getDefaultLanguage();

        $validator = Validator::make($request->all(), [
            'id' => 'required|exists:custom_fields,id',
            'module' => 'required|in:seller,delivery_boy,customer,product',
            'translations' => 'required|array',
            "translations.{$defaultLanguage->id}.name" => 'required|string',
            'type' => 'required|in:text,number,dropdown,file,textarea,date',
            "translations.{$defaultLanguage->id}.options" => 'required_if:type,dropdown',
        ]);

        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        $customField = CustomField::withoutGlobalScope('module')->find($request->id);
        if (!$customField) {
            return CommonHelper::responseError('custom_field_not_found');
        }

        $sellerId = $this->currentSellerId();
        if ($sellerId && $customField->seller_id !== $sellerId) {
            return CommonHelper::responseError('not_authorized');
        }
        // Same module rule as save(): a seller works with product and delivery-boy fields only (a seller field moved to
        // customer / seller would show in every registration form).
        if ($sellerId && !in_array($request->module, ['product', 'delivery_boy'], true)) {
            return CommonHelper::responseError('not_authorized');
        }

        $defaultData = $request->translations[$defaultLanguage->id];
        if ($request->type === 'dropdown' && !$this->parseOptions('dropdown', $defaultData['options'] ?? null)) {
            return CommonHelper::responseError(__('validation.required', ['attribute' => 'options']));
        }

        // Saved values this edit would orphan (removed/renamed option, new type or module): agreement box first.
        $impact = $this->editImpact($customField, $request->type, $request->module, $defaultData['options'] ?? null);
        if ($impact['records'] > 0 && !($request->input('confirm') == 1 || $request->input('agreement') == 1)) {
            return CommonHelper::responseError('custom_field_update_agreement_required');
        }

        DB::transaction(function () use ($request, $customField, $defaultData, $impact) {
            foreach ($impact['row_changes'] as $rowId => $values) {
                DB::table($impact['table'])->where('id', $rowId)
                    ->update(['custom_field_values' => json_encode($values ?: new \stdClass(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
            }
            $customField->module = $request->module;
            if (in_array($request->module, ['customer', 'delivery_boy'])) {
                $customField->module_id = 1;
            }
            $customField->name = $defaultData['name'];
            $customField->type = $request->type;
            $customField->options = $this->parseOptions($request->type, $defaultData['options'] ?? null);
            $customField->is_required = $request->boolean('is_required');
            if ($request->has('status')) {
                $customField->status = $request->boolean('status');
            }
            $customField->sort_order = $request->sort_order ?? $customField->sort_order;
            $customField->save();

            foreach ($request->translations as $languageId => $data) {
                $customField->saveTranslation((int) $languageId, [
                    'name' => $data['name'] ?? '',
                    'options' => $this->parseOptions($request->type, $data['options'] ?? null),
                ]);
            }
        });

        if ($impact['file_paths']) {
            \App\Services\ProductDeletionService::deleteFiles($impact['file_paths']);
        }

        return CommonHelper::responseSuccessWithData('custom_field_updated_successfully', $customField);
    }

    /**
     * What an edit does to saved values. Type or module change: every saved value is removed (and a file field's
     * uploads deleted). Dropdown: records whose selected option is removed or renamed lose that value.
     */
    private function editImpact(CustomField $field, ?string $newType, ?string $newModule, $newOptions): array
    {
        $usage = $this->fieldUsage($field);
        $key = (string) $field->id;
        $impact = ['table' => $usage['table'], 'reason' => null, 'records' => 0, 'files' => 0, 'file_paths' => [],
            'removed_options' => [], 'row_changes' => []];
        if (!$usage['rows']) {
            return $impact;
        }
        $typeChanged = $newType !== null && $newType !== $field->type;
        $moduleChanged = $newModule !== null && $newModule !== $field->module;
        if ($typeChanged || $moduleChanged) {
            $impact['reason'] = $moduleChanged ? 'module' : 'type';
            foreach ($usage['rows'] as $rowId => $values) {
                unset($values[$key]);
                $impact['row_changes'][$rowId] = $values;
            }
            if ($field->type === 'file') {
                $impact['file_paths'] = $usage['files'];
            }
        } elseif ($field->type === 'dropdown') {
            $kept = $this->parseOptions('dropdown', $newOptions) ?? [];
            $old = is_array($field->options) ? $field->options : (json_decode((string) $field->options, true) ?: []);
            $removed = array_values(array_diff($old, $kept));
            $counts = [];
            foreach ($usage['rows'] as $rowId => $values) {
                $value = $values[$key];
                $selected = is_array($value) ? $value : [$value];
                $gone = array_values(array_filter($selected, fn ($v) => is_string($v) && $v !== '' && !in_array($v, $kept, true)));
                if (!$gone) {
                    continue;
                }
                foreach ($gone as $v) {
                    $counts[$v] = ($counts[$v] ?? 0) + 1;
                }
                if (is_array($value)) {
                    $values[$key] = array_values(array_diff($value, $gone));
                } else {
                    unset($values[$key]);
                }
                $impact['row_changes'][$rowId] = $values;
            }
            if ($impact['row_changes']) {
                $impact['reason'] = 'options';
            }
            foreach (array_unique(array_merge($removed, array_keys($counts))) as $option) {
                if (isset($counts[$option])) {
                    $impact['removed_options'][] = ['option' => $option, 'records' => $counts[$option]];
                }
            }
        }
        $impact['records'] = count($impact['row_changes']);
        $impact['files'] = count($impact['file_paths']);
        return $impact;
    }

    /** Edit dialog data: which saved values the edit would remove (same payload as update). */
    public function updatePreview(Request $request)
    {
        $customField = CustomField::withoutGlobalScope('module')->find($request->id);
        if (!$customField) {
            return CommonHelper::responseError('custom_field_not_found');
        }
        $sellerId = $this->currentSellerId();
        if ($sellerId && $customField->seller_id !== $sellerId) {
            return CommonHelper::responseError('not_authorized');
        }
        $defaultLanguage = $this->languageService->getDefaultLanguage();
        $options = $request->input("translations.{$defaultLanguage->id}.options");
        $impact = $this->editImpact($customField, $request->type, $request->module, $options);
        return CommonHelper::responseWithData([
            'id' => $customField->id,
            'name' => $customField->name,
            'module' => $customField->module,
            'old_type' => $customField->type,
            'reason' => $impact['reason'],
            'records' => $impact['records'],
            'files' => $impact['files'],
            'removed_options' => $impact['removed_options'],
            'needs_agreement' => $impact['records'] > 0,
        ]);
    }

    /** Where each module keeps its custom field values (JSON keyed by custom_field_id). */
    private const VALUE_TABLES = [
        'seller' => 'sellers',
        'delivery_boy' => 'delivery_boys',
        'customer' => 'users',
        'product' => 'products',
    ];

    /**
     * Records holding a value for this field, and for a file field the stored files.
     * Reads the raw JSON (query builder: soft-deleted rows included, no model accessors).
     */
    private function fieldUsage(CustomField $field): array
    {
        $table = self::VALUE_TABLES[$field->module] ?? null;
        $usage = ['table' => $table, 'rows' => [], 'files' => []];
        if (!$table || !\Illuminate\Support\Facades\Schema::hasColumn($table, 'custom_field_values')) {
            return $usage;
        }
        $key = (string) $field->id;
        \Illuminate\Support\Facades\DB::table($table)
            ->where('custom_field_values', 'like', '%"' . $key . '"%')
            ->select('id', 'custom_field_values')
            ->orderBy('id')
            ->chunk(500, function ($rows) use (&$usage, $key) {
                foreach ($rows as $row) {
                    $values = json_decode((string) $row->custom_field_values, true);
                    if (!is_array($values) || !array_key_exists($key, $values)) {
                        continue;
                    }
                    $usage['rows'][$row->id] = $values;
                    $value = $values[$key];
                    foreach ((is_array($value) ? $value : [$value]) as $path) {
                        if (is_string($path) && trim($path) !== '') {
                            $usage['files'][] = trim($path);
                        }
                    }
                }
            });
        $usage['files'] = array_values(array_unique($usage['files']));
        return $usage;
    }

    /** Delete dialog data: how many records use the field and, for a file field, how many files go with it. */
    public function deletePreview(Request $request)
    {
        $customField = CustomField::withoutGlobalScope('module')->find($request->id);
        if (!$customField) {
            return CommonHelper::responseError('custom_field_not_found');
        }
        $sellerId = $this->currentSellerId();
        if ($sellerId && $customField->seller_id !== $sellerId) {
            return CommonHelper::responseError('not_authorized');
        }
        $usage = $this->fieldUsage($customField);
        $isFile = $customField->type === 'file';
        return CommonHelper::responseWithData([
            'id' => $customField->id,
            'name' => $customField->name,
            'type' => $customField->type,
            'module' => $customField->module,
            'is_file' => $isFile,
            'records' => count($usage['rows']),
            'files' => $isFile ? count($usage['files']) : 0,
            // Any field that holds values (every type) needs the agreement box; an unused field deletes directly.
            'needs_agreement' => count($usage['rows']) > 0,
        ]);
    }

    public function delete(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|exists:custom_fields,id',
        ]);

        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        $customField = CustomField::withoutGlobalScope('module')->find($request->id);
        if (!$customField) {
            return CommonHelper::responseError('custom_field_not_found');
        }

        $sellerId = $this->currentSellerId();
        if ($sellerId && $customField->seller_id !== $sellerId) {
            return CommonHelper::responseError('not_authorized');
        }

        // Any field type: its value is removed from every seller / delivery boy / customer / product record that has
        // one (needs the agreement box). A file field also takes its uploads: files from storage (local and
        // external) and their Media rows.
        $usage = $this->fieldUsage($customField);
        if ($usage['rows'] && !($request->input('confirm') == 1 || $request->input('agreement') == 1)) {
            return CommonHelper::responseError('custom_field_delete_agreement_required');
        }
        $files = $customField->type === 'file' ? $usage['files'] : [];
        \Illuminate\Support\Facades\DB::transaction(function () use ($customField, $usage) {
            foreach ($usage['rows'] as $rowId => $values) {
                unset($values[(string) $customField->id]);
                \Illuminate\Support\Facades\DB::table($usage['table'])->where('id', $rowId)
                    ->update(['custom_field_values' => json_encode($values ?: new \stdClass(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
            }
            $customField->delete();
        });
        if ($files) {
            \App\Services\ProductDeletionService::deleteFiles($files);
        }

        return CommonHelper::responseSuccess('custom_field_deleted_successfully');
    }

    public function updateStatus(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|exists:custom_fields,id',
            'status' => 'required|in:0,1',
        ]);

        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        $customField = CustomField::withoutGlobalScope('module')->find($request->id);
        if (!$customField) {
            return CommonHelper::responseError('custom_field_not_found');
        }

        $sellerId = $this->currentSellerId();
        if ($sellerId && $customField->seller_id !== $sellerId) {
            return CommonHelper::responseError('not_authorized');
        }

        $customField->status = (int) $request->status;
        $customField->save();

        return CommonHelper::responseSuccess('custom_field_status_updated_successfully');
    }

    /**
     * Normalize dropdown options into an array. Accepts a JSON array string, or a
     * comma/newline separated plain string coming from the admin panel textarea.
     */
    private function parseOptions($type, $options)
    {
        if ($type !== 'dropdown') {
            return null;
        }

        if (empty($options)) {
            return [];
        }

        // Nested arrays/objects are not options (trim() on them threw a 500).
        $clean = fn (array $list) => array_values(array_filter(
            array_map(fn ($v) => is_scalar($v) ? trim((string) $v) : '', $list), fn ($v) => $v !== ''));

        if (is_array($options)) {
            return $clean($options);
        }

        $decoded = json_decode((string) $options, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            return $clean($decoded);
        }

        $parts = preg_split('/[\r\n,]+/', (string) $options);

        return array_values(array_filter(array_map('trim', $parts), fn ($v) => $v !== ''));
    }
}
