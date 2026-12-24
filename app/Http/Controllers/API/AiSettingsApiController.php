<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\Ai\AiException;
use App\Services\Ai\AiManager;
use App\Services\Ai\AiProviders;
use App\Services\Ai\AiSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Settings > AI Settings (ported from SnapBuy 1.6.0): every supported AI provider with its own key, model and base URL;
 * one is active and AI can be switched off as a whole. Keys are stored encrypted and only ever sent back masked.
 *   GET  ai_settings            providers, active one, on / off
 *   POST ai_settings/save       provider, api_key, model, base_url, activate
 *   POST ai_settings/toggle     enabled
 *   POST ai_settings/models     models the key can use
 *   POST ai_settings/test       one tiny prompt
 *   GET  ai_settings/usage      calls per feature, last 30 days
 *   GET  ai_settings/status     enabled, provider, model (for AI buttons)
 * Used by chat replies, blog writing, translations and the AI prompt endpoint (apps, website, seller panel).
 */
class AiSettingsApiController extends Controller
{
    /** Whether the AI buttons should show, for every panel page. */
    public function status()
    {
        $sellerId = \App\Services\Ai\SellerAiPolicy::currentSellerId();
        return CommonHelper::responseWithData([
            'enabled'  => AiSettings::enabled(),
            'provider' => $sellerId ? null : AiSettings::provider(),
            'model'    => $sellerId ? null : AiSettings::model(),
            'tones'    => \App\Services\Ai\AiWriter::TONES,
            // Seller logins: what Seller AI access allows them and their usage this month.
            'seller'   => $sellerId ? \App\Services\Ai\SellerAiPolicy::forSeller($sellerId) : null,
        ]);
    }

    /** GET ai_settings/seller_access: the seller policy and this month's usage of the sellers who used AI most. */
    public function sellerAccess()
    {
        $top = [];
        try {
            if (\Illuminate\Support\Facades\Schema::hasColumn('ai_usage_logs', 'seller_id')) {
                $top = DB::table('ai_usage_logs')->whereNotNull('ai_usage_logs.seller_id')->where('ai_usage_logs.created_at', '>=', now()->startOfMonth())
                    ->leftJoin('sellers', 'sellers.id', '=', 'ai_usage_logs.seller_id')
                    ->groupBy('ai_usage_logs.seller_id', 'sellers.store_name')
                    ->select('ai_usage_logs.seller_id', 'sellers.store_name', DB::raw('COUNT(*) as calls'),
                        DB::raw('COALESCE(SUM(input_tokens),0) + COALESCE(SUM(output_tokens),0) as tokens'))
                    ->orderByDesc('tokens')->limit(10)->get()->all();
            }
        } catch (\Throwable $e) {
            $top = [];
        }
        return CommonHelper::responseWithData(['policy' => \App\Services\Ai\SellerAiPolicy::get(), 'top_sellers' => $top]);
    }

    /** POST ai_settings/seller_access: enabled, monthly_tokens, features[chat|product][enabled|monthly_tokens] */
    public function saveSellerAccess(Request $request)
    {
        $policy = \App\Services\Ai\SellerAiPolicy::save($request->only(['enabled', 'monthly_tokens', 'features']));
        return CommonHelper::responseSuccessWithData('settings_saved_successfully', ['policy' => $policy]);
    }

    /**
     * The AI tab of the settings page: every provider in the catalogue with its saved
     * model, masked key and whether it is ready, plus which one is active.
     */
    public function settings()
    {
        return CommonHelper::responseWithData($this->settingsPayload());
    }

    /**
     * Save one provider's key, model and base URL; `activate` also makes it the one the
     * panel uses. A provider can only be activated once it is ready.
     */
    public function saveSettings(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'provider' => 'required|string',
            'api_key'  => 'nullable|string|max:500',
            'model'    => 'nullable|string|max:150',
            'base_url' => 'nullable|url|max:300',
            'activate' => 'nullable|boolean',
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }
        $id = (string) $request->provider;
        if (!AiProviders::exists($id)) {
            return CommonHelper::responseError('ai_provider_invalid');
        }

        if (AiProviders::get($id)['base_url_editable'] && trim((string) $request->input('base_url', '')) !== ''
            && !AiManager::baseUrlAllowed((string) $request->input('base_url'))) {
            return CommonHelper::responseError('ai_base_url_not_allowed');
        }

        // Only the fields sent are changed, so "activate" alone needs no key re-entry.
        if ($request->hasAny(['api_key', 'model', 'base_url'])) {
            $current = AiSettings::config($id);
            // A saved key stays with the address it was saved for (see providerFromRequest).
            $typedKey = trim((string) $request->input('api_key', ''));
            $keepsKey = !$request->has('api_key') || AiSettings::isMask($typedKey);
            if (AiProviders::get($id)['base_url_editable'] && $request->has('base_url') && $keepsKey && $current['api_key'] !== ''
                && rtrim(trim((string) $request->input('base_url', '')), '/') !== rtrim($current['base_url'], '/')) {
                return CommonHelper::responseError('ai_reenter_key_for_new_url');
            }
            AiSettings::saveConfig(
                $id,
                $request->has('api_key') ? (string) $request->input('api_key', '') : null,
                $request->has('model') ? (string) $request->input('model', '') : $current['model'],
                $request->has('base_url') ? (string) $request->input('base_url', '') : $current['base_url']
            );
        }

        if ($request->boolean('activate')) {
            if (!AiSettings::configured($id)) {
                return CommonHelper::responseErrorWithData('ai_provider_not_ready', $this->settingsPayload());
            }
            AiSettings::activate($id);
        }

        return CommonHelper::responseWithData($this->settingsPayload());
    }

    /** AI on or off for the whole panel. */
    public function toggle(Request $request)
    {
        $on = $request->boolean('enabled');
        if ($on && !AiSettings::configured(AiSettings::provider())) {
            return CommonHelper::responseErrorWithData('ai_provider_not_ready', $this->settingsPayload());
        }
        AiSettings::setEnabled($on);
        return CommonHelper::responseWithData($this->settingsPayload());
    }

    private function settingsPayload(): array
    {
        $active = AiSettings::provider();
        $providers = [];
        foreach (array_keys(AiProviders::ALL) as $id) {
            $meta = AiProviders::get($id);
            $cfg = AiSettings::config($id);
            $providers[] = [
                'id'                => $id,
                'name'              => $meta['name'],
                'driver'            => $meta['driver'],
                'base_url'          => $cfg['base_url'],
                'base_url_editable' => $meta['base_url_editable'],
                'key_required'      => $meta['key_required'],
                'key_url'           => $meta['key_url'],
                'api_key'           => AiSettings::mask($cfg['api_key']),
                'model'             => $cfg['model'],
                'configured'        => AiSettings::configured($id),
                'active'            => $id === $active,
            ];
        }
        return [
            'enabled'   => (string) Setting::get_value('ai_enabled') !== '0' && AiSettings::configured($active),
            'active'    => $active,
            'providers' => $providers,
        ];
    }

    /**
     * Models the given key can use. The key field may still hold the stored key's
     * mask (or be empty); then that provider's stored key is used, so "load models"
     * works without retyping it.
     */
    public function models(Request $request)
    {
        try {
            $provider = $this->providerFromRequest($request);
            return CommonHelper::responseWithData($provider->listModels());
        } catch (AiException $e) {
            return CommonHelper::responseError($e->getMessage());
        }
    }

    /** One tiny prompt against the given provider, key and model. */
    public function test(Request $request)
    {
        if (trim((string) $request->input('model')) === '') {
            return CommonHelper::responseError('ai_model_not_selected');
        }
        try {
            $reply = $this->providerFromRequest($request)
                ->generate('Reply with the single word OK.', ['max_tokens' => 512, 'timeout' => 30]);
            return CommonHelper::responseWithData(['reply' => mb_substr(trim($reply->text), 0, 60), 'model' => $reply->model]);
        } catch (AiException $e) {
            return CommonHelper::responseError($e->getMessage());
        }
    }

    /** Calls per feature over the last 30 days. */
    public function usage()
    {
        try {
            $rows = DB::table('ai_usage_logs')
                ->where('created_at', '>=', now()->subDays(30))
                ->groupBy('feature')
                ->select(
                    'feature',
                    DB::raw('COUNT(*) as calls'),
                    DB::raw('SUM(CASE WHEN ok = 1 THEN 0 ELSE 1 END) as failed'),
                    DB::raw('COALESCE(SUM(input_tokens), 0) as input_tokens'),
                    DB::raw('COALESCE(SUM(output_tokens), 0) as output_tokens')
                )
                ->orderByDesc('calls')
                ->get();
        } catch (\Throwable $e) {
            $rows = collect();
        }
        return CommonHelper::responseWithData($rows);
    }

    private function providerFromRequest(Request $request)
    {
        $id = (string) $request->input('provider', AiSettings::provider());
        if (!AiProviders::exists($id)) {
            throw new AiException('ai_provider_invalid');
        }
        $stored = AiSettings::config($id);
        $key = trim((string) $request->input('api_key', ''));
        if ($key === '' || AiSettings::isMask($key)) {
            $key = $stored['api_key'];
        }
        if ($key === '' && AiProviders::get($id)['key_required']) {
            throw new AiException('ai_api_key_not_configured');
        }
        $base = trim((string) $request->input('base_url', '')) ?: $stored['base_url'];
        // The stored key only ever goes to the address it was saved for; a new address
        // needs the key typed again, so the key cannot be sent somewhere else.
        if (AiProviders::get($id)['base_url_editable'] && $key !== '' && $key === $stored['api_key']
            && rtrim($base, '/') !== rtrim($stored['base_url'], '/')) {
            throw new AiException('ai_reenter_key_for_new_url');
        }
        return AiManager::makeProvider($id, $key, trim((string) $request->input('model', '')), $base);
    }
}
