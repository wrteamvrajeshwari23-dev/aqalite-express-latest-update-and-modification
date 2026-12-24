<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Settings of a shipping add-on (Shiprocket): one row per provider for the admin's own account (seller_id 0) and, in
 * "Seller own account" mode, one per seller. Columns are generic so any courier add-on can use them (its module.json
 * says which: payment_mode, username, password, additional_data_1 ...); values without a column go in `extra`.
 * Secrets are encrypted at rest. The panel gets them only outside demo mode (PluginApiController::settingsPayload).
 */
class ShippingConfiguration extends Model
{
    protected $table = 'shipping_configurations';
    protected $guarded = [];

    public const SECRET_COLUMNS = ['password', 'secret_key', 'webhook_secret_key'];

    protected $casts = [
        'seller_id' => 'integer',
        'status' => 'boolean',
        'extra' => 'array',
        'password' => \App\Casts\SafeEncrypted::class,
        'secret_key' => \App\Casts\SafeEncrypted::class,
        'webhook_secret_key' => \App\Casts\SafeEncrypted::class,
    ];

    public static function forProvider(string $provider, int $sellerId = 0): self
    {
        return self::firstOrNew(['provider' => $provider, 'seller_id' => $sellerId]);
    }

    /** Saved values for the panel: secrets blanked. */
    public function exposedValues(array $columns): array
    {
        $out = [];
        foreach ($columns as $column) {
            $out[$column] = in_array($column, self::SECRET_COLUMNS, true) ? '' : (string) ($this->{$column} ?? '');
        }
        return $out;
    }

    /** Which secrets are saved (so the panel can say "leave blank to keep"). */
    public function secretsSet(): array
    {
        $out = [];
        foreach (self::SECRET_COLUMNS as $column) {
            $out[$column] = (string) ($this->{$column} ?? '') !== '';
        }
        return $out;
    }

    public function policy(string $key, $default = null)
    {
        return data_get($this->extra ?? [], $key, $default);
    }

    public function setPolicy(string $key, $value): void
    {
        $extra = $this->extra ?? [];
        $extra[$key] = $value;
        $this->extra = $extra;
    }
}
