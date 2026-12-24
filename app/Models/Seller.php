<?php

namespace App\Models;

use App\Traits\HasTranslations;
use App\Traits\HasModuleContext;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Seller extends Model
{
    // Deleted sellers are soft-deleted (orders and payouts keep pointing at them); see SellerDeletionService.
    use HasFactory, HasTranslations, HasModuleContext, SoftDeletes, \App\Traits\HasPrivateDocumentUrls, \App\Traits\ScopedToAdminZone;

    protected $translatable = [
        'name',
        'store_name',
        'store_description',
    ];

    protected $translationModel = 'SellerTranslation';

    protected $hidden = [];
    protected $appends = ['custom_field_urls', 'logo_url', 'national_identity_card_url', 'address_proof_url', 'tax_name', 'tax_number', 'pan_number', 'categories_array', 'category_access', 'pickup_store_timings_array', 'translations'];

    protected $casts = [
        'custom_field_values' => 'array',
        // Money in a float column: no floating-point noise (1962.300048828125) in the panel or the apps.
        'balance' => \App\Casts\Money::class,
    ];

    /**
     * Customer API: a seller is public data only.
     *
     * The customer endpoints (customer/*) embed the Seller model in product rows, the sellers list, the cart, orders ...
     * and the model has no hidden fields, so every visitor, signed in or not, received the seller's whole record: e-mail,
     * mobile, balance, commission, tax / PAN numbers, identity documents, admin switches, locations. Serialising a
     * Seller for a customer request now keeps only the fields below.
     *
     * EM-145: the filter used to apply only to customer/* paths and every other context got the whole row. It is now
     * the other way round: the whole record is given only in a known trusted context (see fullRecordAllowed()); any
     * other request, including an anonymous call to a route outside customer/*, gets the public fields.
     */
    public const CUSTOMER_PUBLIC_FIELDS = [
        'id', 'name', 'store_name', 'slug', 'logo', 'logo_url', 'store_description', 'translations',
        'self_pickup_mode', 'door_step_mode',
        // set by the customer sellers list (select / withCount)
        'distance', 'total_products', 'max_deliverable_distance',
    ];

    /** Added for a signed-in customer only: where to collect a self-pickup order. */
    public const CUSTOMER_PICKUP_FIELDS = [
        'pickup_store_address', 'pickup_latitude', 'pickup_longitude', 'pickup_store_timings', 'pickup_store_timings_array',
    ];

    /** True while a customer API request is being answered (a console command, a queue worker and the panels have another path). */
    public static function servingCustomerApi(): bool
    {
        $request = request();
        return $request && $request->is('customer/*', 'api/customer/*');
    }

    /**
     * Trusted contexts that may serialise the whole Seller / the shop's cost price: console and queue work, a signed-in
     * panel user (admin, seller, seller staff, delivery boy: guard `api`, or the `web` session), and the panel login
     * response (the user just proved their password). Everything else, customer/* included, is public data only.
     */
    public static function fullRecordAllowed(): bool
    {
        if (app()->runningInConsole()) {
            return true;
        }
        $request = request();
        if (!$request || self::servingCustomerApi()) {
            return false;
        }
        if ($request->is('api/login') && $request->isMethod('post')) {
            return true;
        }
        return auth('api')->check() || auth('web')->check();
    }

    public function toArray()
    {
        $array = parent::toArray();
        if (self::fullRecordAllowed()) {
            return $array;
        }
        $keep = self::CUSTOMER_PUBLIC_FIELDS;
        if (auth('api-customers')->check()) {
            $keep = array_merge($keep, self::CUSTOMER_PICKUP_FIELDS);
        }
        return \Illuminate\Support\Arr::only($array, $keep);
    }

    public static $statusRegistered = 0;
    public static $statusActive = 1;
    public static $statusRejected = 2;
    public static $statusDeactivated = 3;
    public static $statusRemoved = 7;
    public static $statusBlocked = 4;

    protected static function booted()
    {
        // Every new seller starts with a copy of the admin's invoice + delivery receipt settings (then independent).
        static::created(function (Seller $seller) {
            try {
                \App\Services\InvoiceSettingsService::copyAdminDefaultsToSeller((int) $seller->id);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Seller invoice settings not copied', ['seller_id' => $seller->id, 'error' => $e->getMessage()]);
            }
            // ...and its default store page (app bar / site header + a grid of its products), see SellerPage.
            SellerPage::ensureDefaultFor($seller);
        });
    }

    public static $Registered = "Registered";
    public static $Active = "Active";
    public static $Rejected = "Rejected";
    public static $Deactivated = "Deactivated";
    public static $Removed = "Removed";
    public static $Blocked = "Blocked";

    public function getLogoUrlAttribute()
    {
        if ($this->logo) {
            $logo_url = \App\Helpers\MediaStorage::url($this->logo);
            return $logo_url;
        }
        return $this->logo;
    }

    /**
     * tax_name/tax_number/pan_number/national_identity_card/address_proof were dropped as
     * columns - they now live in custom_field_values under the module=seller CustomField with
     * the matching name (seeded in version_4_0_0). These accessors keep every existing consumer
     * (e.g. RegisteredSellers.vue reading seller.tax_name / seller.national_identity_card_url)
     * working unchanged.
     */
    private function customFieldValueByName(string $name)
    {
        // Resolved once per request: this accessor runs for every seller row x 5 appended
        // attributes, and the field ids never change within a request.
        static $fieldIds = [];
        if (!array_key_exists($name, $fieldIds)) {
            $fieldIds[$name] = CustomField::where('module', 'seller')->where('name', $name)->value('id');
        }
        $fieldId = $fieldIds[$name];
        if (!$fieldId) {
            return null;
        }
        $values = $this->custom_field_values ?? [];
        return $values[$fieldId] ?? null;
    }

    public function getTaxNameAttribute()
    {
        return $this->customFieldValueByName('Tax Name');
    }

    public function getTaxNumberAttribute()
    {
        return $this->customFieldValueByName('Tax Number');
    }

    public function getPanNumberAttribute()
    {
        return $this->customFieldValueByName('PAN Number');
    }

    public function getNationalIdentityCardUrlAttribute()
    {
        $path = $this->customFieldValueByName('NID (National ID)');
        return $path ? \App\Helpers\MediaStorage::url($path) : $path;
    }

    public function getAddressProofUrlAttribute()
    {
        $path = $this->customFieldValueByName('Address Proof');
        return $path ? \App\Helpers\MediaStorage::url($path) : $path;
    }

    public function admin()
    {
        return $this->belongsTo(Admin::class, 'admin_id', 'id');
    }

    /**
     * A seller uses their own drivers only when the admin's global switch is on AND the
     * seller's own delivery_boy_source is 'own'.
     */
    public function usesOwnFleet(): bool
    {
        return $this->delivery_boy_source === 'own' && Setting::sellerOwnDriversAllowed();
    }

    public function city()
    {
        return $this->belongsTo(City::class, 'city_id', 'id');
    }
    /**
     * Active sellers whose module is active too - the ones a delivery boy may register to.
     * Ignores the request-module global scope so the list spans every active module.
     * $cityId limits it to sellers serving that city.
     */
    public static function registrableForDeliveryBoy($cityId = null)
    {
        $query = static::withoutGlobalScope('module')
            ->where('sellers.status', self::$statusActive)
            ->whereIn('sellers.module_id', Module::where('status', 1)->select('id'))
            // Only sellers who actually run their own drivers can take a registration, and
            // only while the admin's global "Allow Sellers' Own Drivers" switch is on.
            ->where('sellers.delivery_boy_source', 'own');

        if (!Setting::sellerOwnDriversAllowed()) {
            $query->whereRaw('1 = 0');
        }

        // sellers.city_id is a comma-separated list of the cities the seller serves.
        // A list of cities means the seller must serve every one of them.
        foreach (array_filter((array) $cityId) as $id) {
            $query->whereRaw('FIND_IN_SET(?, sellers.city_id)', [(int) $id]);
        }

        return $query;
    }

    public function module()
    {
        return $this->belongsTo(Module::class, 'module_id', 'id');
    }
    public function categories()
    {
        return $this->belongsToMany(Category::class, 'sellers', 'id', 'categories');
    }
    public function products()
    {
        return $this->hasMany(Product::class, 'seller_id', 'id');
    }
    public const CATEGORY_ACCESS_ALL = 'all';
    public const CATEGORY_ACCESS_SELECTED = 'selected';

    /** Per-request memo of allowedCategoryIds() (keyed by seller); see flushAllowedCategoryCache(). */
    protected static $allowedCategoryCache = [];

    /**
     * 'all' (every active category of the seller's module, resolved live) or 'selected' (the sellers.categories list
     * plus the sub-categories of each chosen category). Anything else, or a row loaded without the column, is 'selected'.
     */
    public function getCategoryAccessAttribute($value)
    {
        return self::normalizeCategoryAccess($value);
    }

    public static function normalizeCategoryAccess($value, ?string $default = null): string
    {
        $value = strtolower(trim((string) $value));
        if (in_array($value, [self::CATEGORY_ACCESS_ALL, self::CATEGORY_ACCESS_SELECTED], true)) {
            return $value;
        }
        return $default ?? self::CATEGORY_ACCESS_SELECTED;
    }

    /** Category access new sellers start with (Settings > Seller Setting). */
    public static function defaultCategoryAccess(): string
    {
        return self::normalizeCategoryAccess(Setting::get_value('seller_default_category_access'), self::CATEGORY_ACCESS_ALL);
    }

    /**
     * Category access a save request asks for (keeps older apps working):
     *  - category_access sent ('all' / 'selected')    -> that value
     *  - else a category list sent (categories_ids or categories) -> 'selected'
     *  - else the seller's current access (edit), or the default for new sellers (Settings > Seller Setting).
     * Pass $locked = true when the caller may not change it (a seller editing their own profile).
     */
    public static function categoryAccessFromRequest(\Illuminate\Http\Request $request, ?self $existing = null, bool $locked = false): string
    {
        if ($existing && $locked) {
            return $existing->category_access;
        }
        $sent = strtolower(trim((string) $request->input('category_access', '')));
        if (in_array($sent, [self::CATEGORY_ACCESS_ALL, self::CATEGORY_ACCESS_SELECTED], true)) {
            return $sent;
        }
        $list = $request->input('categories_ids', $request->input('categories'));
        $list = is_array($list) ? implode(',', $list) : (string) $list;
        if (trim($list, " ,") !== '') {
            return self::CATEGORY_ACCESS_SELECTED;
        }
        return $existing ? $existing->category_access : self::defaultCategoryAccess();
    }

    public function hasAllCategories(): bool
    {
        return $this->category_access === self::CATEGORY_ACCESS_ALL;
    }

    /** The categories stored for the seller (sellers.categories), as ints. */
    public function selectedCategoryIds(): array
    {
        return array_values(array_unique(array_filter(array_map('intval', explode(',', (string) ($this->attributes['categories'] ?? ''))))));
    }

    /**
     * Every category the seller may use, as ints. The one place that decides it; use it for permission checks and
     * category lists instead of reading sellers.categories.
     *  - 'all':      every active category of the seller's module (new categories are included automatically).
     *  - 'selected': the stored list plus all current and future sub-categories of each chosen category.
     * Memoized per request; Category saves / deletes flush the memo.
     */
    public function allowedCategoryIds(): array
    {
        $access = $this->category_access;
        $moduleId = (int) ($this->attributes['module_id'] ?? 0);
        $selected = $this->selectedCategoryIds();
        $key = $access === self::CATEGORY_ACCESS_ALL ? 'all|' . $moduleId : 'sel|' . implode(',', $selected);
        if (!array_key_exists($key, self::$allowedCategoryCache)) {
            if ($access === self::CATEGORY_ACCESS_ALL) {
                $query = Category::withoutGlobalScopes()->where('status', 1);
                if ($moduleId) {
                    $query->where('module_id', $moduleId);
                }
                $ids = $query->pluck('id')->map(fn ($id) => (int) $id)->all();
            } else {
                $ids = $selected ? array_merge($selected, self::descendantCategoryIds($selected)) : [];
            }
            self::$allowedCategoryCache[$key] = array_values(array_unique($ids));
        }
        return self::$allowedCategoryCache[$key];
    }

    /**
     * The top of the seller's category tree, for "main categories" lists: the stored list for 'selected' (as before),
     * and the allowed categories whose parent is not allowed (normally the root categories) for 'all'.
     */
    public function allowedRootCategoryIds(): array
    {
        if (!$this->hasAllCategories()) {
            return $this->selectedCategoryIds();
        }
        $allowed = $this->allowedCategoryIds();
        if (!$allowed) {
            return [];
        }
        $set = array_fill_keys($allowed, true);
        return Category::withoutGlobalScopes()->whereIn('id', $allowed)->get(['id', 'parent_id'])
            ->filter(fn ($c) => !isset($set[(int) $c->parent_id]))->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
    }

    /** Number of sellers (optionally of one module) with category access 'all': they get new categories automatically. */
    public static function countWithAllCategories(?int $moduleId = null): int
    {
        $query = static::withoutGlobalScopes()->whereNull('deleted_at')->where('category_access', self::CATEGORY_ACCESS_ALL);
        if ($moduleId) {
            $query->where('module_id', $moduleId);
        }
        return $query->count();
    }

    /**
     * allowedCategoryIds() for a seller id (loads only the needed columns, any module; deleted sellers count as missing). [] when the
     * seller does not exist.
     */
    public static function allowedCategoryIdsFor($sellerId): array
    {
        if (!$sellerId) {
            return [];
        }
        $seller = static::withoutGlobalScope('module')->select('id', 'module_id', 'categories', 'category_access')->find((int) $sellerId);
        return $seller ? $seller->allowedCategoryIds() : [];
    }

    /** Same as allowedCategoryIdsFor(), by seller slug. null when the seller does not exist. */
    public static function allowedCategoryIdsForSlug($slug): ?array
    {
        $seller = static::select('id', 'module_id', 'categories', 'category_access')->where('slug', $slug)->first();
        return $seller ? $seller->allowedCategoryIds() : null;
    }

    public static function flushAllowedCategoryCache(): void
    {
        self::$allowedCategoryCache = [];
    }

    /** All sub-category ids (any depth) of the given categories. */
    private static function descendantCategoryIds(array $parentIds): array
    {
        $all = [];
        $seen = array_fill_keys($parentIds, true);
        while ($parentIds) {
            $children = Category::withoutGlobalScopes()->whereIn('parent_id', $parentIds)->pluck('id')->map(fn ($id) => (int) $id)->all();
            $children = array_values(array_filter($children, fn ($id) => !isset($seen[$id])));
            foreach ($children as $id) {
                $seen[$id] = true;
            }
            $all = array_merge($all, $children);
            $parentIds = $children;
        }
        return $all;
    }

    public function getCategoriesArrayAttribute()
    {
        // Memoized per request by category list + language: sellers commonly share the same
        // categories and this accessor is appended to every serialized seller.
        // Shape unchanged (names joined by ", "); for 'all' it lists every active category of the module.
        static $cache = [];
        $categoriesArray = $this->hasAllCategories()
            ? $this->allowedCategoryIds()
            : (is_string($this->categories) ? explode(',', $this->categories) : []);
        $key = implode(',', $categoriesArray) . '|' . \App\Services\LanguageService::getCurrentId();
        if (!isset($cache[$key])) {
            $categoryNames = Category::with('translations')->whereIn('id', $categoriesArray)->get()->map(function ($category) {
                return $category->translated('name');
            })->toArray();
            $cache[$key] = implode(', ', $categoryNames);
        }
        return $cache[$key];
    }

    public function getPickupStoreTimingsArrayAttribute()
    {
        if ($this->pickup_store_timings) {
            return json_decode($this->pickup_store_timings, true);
        }
        return (object)[];
    }

    public function setPickupStoreTimingsAttribute($value)
    {
        if (is_array($value)) {
            $this->attributes['pickup_store_timings'] = json_encode($value);
        } else {
            $this->attributes['pickup_store_timings'] = $value;
        }
    }

    /** Zone Super Admins: sellers whose city list (comma-separated city_id) includes one of their zones. */
    protected static function applyAdminZone(\Illuminate\Database\Eloquent\Builder $query, array $ids): void
    {
        $table = $query->getModel()->getTable();
        $query->where(function ($q) use ($ids, $table) {
            foreach ($ids as $id) {
                $q->orWhereRaw("FIND_IN_SET(?, REPLACE({$table}.city_id, ' ', ''))", [(int) $id]);
            }
        });
    }
}
