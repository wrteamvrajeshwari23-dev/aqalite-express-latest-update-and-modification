<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    use HasFactory;

    public $timestamps = false;
    protected $fillable = ['variable', 'value'];

    public static $codModeGlobal = "global";
    public static $codModeProduct = "product";


    // Whole settings table loaded once per request (one query instead of one per key); get_value()
    // is called all over the codebase, often per-row, so per-key lookups piled up dozens of queries.
    protected static $valueCache = null;

    protected static function booted()
    {
        // Drop the memo whenever a setting is written through the model so later reads in the same request stay fresh.
        static::saved(fn () => self::$valueCache = null);
        static::deleted(fn () => self::$valueCache = null);
    }

    /** Forget the memoised settings (queue workers call this before every job). */
    public static function flushCache(): void
    {
        self::$valueCache = null;
    }

    public static function get_value($name)
    {
        if (self::$valueCache === null) {
            self::$valueCache = self::query()->pluck('value', 'variable')->all();
        }
        return self::$valueCache[$name] ?? '';
    }

    /** Settings kept per module (stored as `<variable>_<module id>`): the items background colours of brands, categories, countries. */
    public const MODULE_WISE = [
        'brand_background_color_mode', 'brand_background_color_light_theme', 'brand_background_color_dark_theme',
        'category_background_color_mode', 'category_background_color_light_theme', 'category_background_color_dark_theme',
        'country_background_color_mode', 'country_background_color_light_theme', 'country_background_color_dark_theme',
    ];

    /** The module of this request (panel / app header X-Module-Id), 1 when none is sent. */
    public static function requestModuleId(): int
    {
        return (int) (request()->header('X-Module-Id') ?: 1) ?: 1;
    }

    /**
     * A setting for one module: `<variable>_<module id>` when that module has its own value, else the old shared
     * `<variable>` (installs that saved it before it was module-wise keep working until the module saves its own).
     */
    public static function moduleValue(string $variable, $moduleId = null)
    {
        $moduleId = $moduleId ?: self::requestModuleId();
        $own = self::get_value($variable . '_' . (int) $moduleId);
        return $own !== '' ? $own : self::get_value($variable);
    }

    /**
     * Global admin switch for sellers using their own drivers. Missing row counts as on so
     * installs that already have sellers on 'own' keep working until an admin turns it off.
     */
    public static function sellerOwnDriversAllowed(): bool
    {
        $value = self::get_value('allow_seller_own_drivers');
        return $value === '' || (int) $value === 1;
    }

    /**
     * Slot type actually in force for a module. Quick Delivery needs One Seller Cart, so a
     * module still saved as 'express' (set before this rule, or One Seller Cart turned off
     * since) behaves as 'fixed' until One Seller Cart is on again.
     */
    public static function effectiveTimeSlotType($moduleId): string
    {
        $type = self::get_value('time_slot_type_' . $moduleId) ?: 'fixed';
        if ($type === 'express' && (int) trim((string) self::get_value('one_seller_cart')) !== 1) {
            return 'fixed';
        }
        return $type;
    }

    public static function set_value($name, $value)
    {
        self::updateOrCreate(['variable' => $name], ['value' => $value]);
        self::$valueCache = null;
    }

    public static function update_value($name, $value)
    {
        $settings = self::where('variable', $name);
        if ($settings->count() == 0) throw new \Exception("Empty Setting for " . $name);

        $setting = $settings->first();
        $setting->value = $value;
        $setting->save();

        self::$valueCache = null;
    }
}
