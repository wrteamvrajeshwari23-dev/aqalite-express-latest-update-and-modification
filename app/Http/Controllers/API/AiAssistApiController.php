<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Services\Ai\AiException;
use App\Services\Ai\AiSettings;
use App\Services\Ai\AiWriter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * "Write with AI" on panel screens. Each route sits under its own module (notification_templates, sms_templates,
 * email_templates, promo_code, products, seller/products), so the module's permissions apply. It only drafts: the
 * screen fills the form and the person saves. Sellers are held to Settings > AI Settings > Seller AI access.
 */
class AiAssistApiController extends Controller
{
    private function run(callable $fn)
    {
        if (!AiSettings::enabled()) {
            return CommonHelper::responseError('ai_is_disabled');
        }
        try {
            return CommonHelper::responseWithData($fn(app(AiWriter::class)));
        } catch (AiException $e) {
            return CommonHelper::responseError($e->getMessage());
        } catch (\Throwable $e) {
            Log::warning('[AI writer] ' . $e->getMessage());
            return CommonHelper::responseError('ai_generation_failed');
        }
    }

    /** POST {notification|sms|email}_templates/ai_write: type, placeholders[], instruction, tone, language, title, message */
    public function template(Request $request, string $channel)
    {
        $placeholders = $request->input('placeholders', []);
        if (is_string($placeholders)) {
            $placeholders = json_decode($placeholders, true) ?: array_filter(explode(',', $placeholders));
        }
        return $this->run(fn (AiWriter $w) => $w->template(
            $channel,
            (string) $request->input('type', ''),
            is_array($placeholders) ? array_slice($placeholders, 0, 40) : [],
            (string) $request->input('instruction', ''),
            $request->input('tone'),
            $request->input('language'),
            (string) $request->input('title', ''),
            (string) $request->input('message', '')
        ));
    }

    /** POST promo_code/ai_suggest: goal, language */
    public function promo(Request $request)
    {
        if (trim((string) $request->input('goal')) === '') {
            return CommonHelper::responseError('ai_goal_required');
        }
        return $this->run(fn (AiWriter $w) => $w->promo((string) $request->input('goal'), $request->input('language')));
    }

    /** POST products/ai_write and seller/products/ai_write: name, category, brand, notes, tone, language */
    public function product(Request $request)
    {
        if (trim((string) $request->input('name')) === '') {
            return CommonHelper::responseError('please_enter_the_product_name');
        }
        return $this->run(fn (AiWriter $w) => $w->product(
            (string) $request->input('name'),
            (string) $request->input('category', ''),
            (string) $request->input('brand', ''),
            (string) $request->input('notes', ''),
            $request->input('tone'),
            $request->input('language')
        ));
    }
}
