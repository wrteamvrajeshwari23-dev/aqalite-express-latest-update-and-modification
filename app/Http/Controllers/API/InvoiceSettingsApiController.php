<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\Seller;
use App\Services\InvoiceSettingsService as Docs;
use Illuminate\Http\Request;

/**
 * Invoice + delivery receipt settings.
 *  - store_settings/invoice_settings[/save|/preview]            admin values (defaults for sellers)
 *  - sellers/invoice_settings/{id}, sellers/invoice_settings/... admin viewing / editing one seller's copy
 *  - seller/invoice_settings[/save|/reset|/preview]             a seller's own copy (seller panel)
 * Four documents: invoice, delivery receipt, POS invoice and POS return receipt (doc=invoice|receipt|pos|return on
 * preview). The admin values of every document are the defaults sellers get.
 */
class InvoiceSettingsApiController extends Controller
{
    // ----- admin values --------------------------------------------------------------------------------------------

    public function show()
    {
        if ($this->isSellerOrRider()) {
            return CommonHelper::responseError('unauthorized_access_2');
        }
        return CommonHelper::responseWithData(Docs::payload(Docs::adminRaw()));
    }

    public function save(Request $request)
    {
        if ($this->isSellerOrRider()) {
            return CommonHelper::responseError('unauthorized_access_2');
        }
        if ($error = Docs::validate($request)) {
            return CommonHelper::responseError($error);
        }
        Docs::saveAdmin($request);
        return CommonHelper::responseSuccessWithData('invoice_settings_saved_successfully', Docs::payload(Docs::adminRaw()));
    }

    /** Invoice Settings > Customer business details (global): on/off, tax ID label, tax column heading. */
    public function businessShow()
    {
        if ($this->isSellerOrRider()) {
            return CommonHelper::responseError('unauthorized_access_2');
        }
        return CommonHelper::responseWithData(['settings' => \App\Services\BusinessDetailsService::settings()]);
    }

    public function businessSave(Request $request)
    {
        if ($this->isSellerOrRider()) {
            return CommonHelper::responseError('unauthorized_access_2');
        }
        \App\Services\BusinessDetailsService::saveSettings($request);
        return CommonHelper::responseSuccessWithData('settings_saved_successfully', ['settings' => \App\Services\BusinessDetailsService::settings()]);
    }

    public function preview(Request $request)
    {
        if ($this->isSellerOrRider()) {
            return CommonHelper::responseError('unauthorized_access_2');
        }
        return $this->renderPreview($request, Docs::adminRaw(), null);
    }

    // ----- admin, one seller's copy ---------------------------------------------------------------------------------

    public function sellerShow($id)
    {
        $seller = $this->sellerForAdmin($id);
        if (!$seller) {
            return CommonHelper::responseError('seller_not_found_2');
        }
        return CommonHelper::responseWithData($this->sellerPayload($seller));
    }

    public function sellerSave(Request $request)
    {
        $seller = $this->sellerForAdmin($request->input('seller_id'));
        if (!$seller) {
            return CommonHelper::responseError('seller_not_found_2');
        }
        if ($error = Docs::validate($request)) {
            return CommonHelper::responseError($error);
        }
        Docs::saveSeller((int) $seller->id, $request);
        return CommonHelper::responseSuccessWithData('invoice_settings_saved_successfully', $this->sellerPayload($seller));
    }

    public function sellerReset(Request $request)
    {
        $seller = $this->sellerForAdmin($request->input('seller_id'));
        if (!$seller) {
            return CommonHelper::responseError('seller_not_found_2');
        }
        Docs::copyAdminDefaultsToSeller((int) $seller->id, true);
        return CommonHelper::responseSuccessWithData('invoice_settings_reset_to_admin_defaults', $this->sellerPayload($seller));
    }

    public function sellerPreview(Request $request)
    {
        $seller = $this->sellerForAdmin($request->input('seller_id'));
        if (!$seller) {
            return CommonHelper::responseError('seller_not_found_2');
        }
        return $this->renderPreview($request, Docs::sellerRaw((int) $seller->id), (int) $seller->id);
    }

    // ----- seller panel, own copy -----------------------------------------------------------------------------------

    public function mine()
    {
        $seller = $this->ownSeller();
        if (!$seller) {
            return CommonHelper::responseError('unauthorized_access_2');
        }
        return CommonHelper::responseWithData($this->sellerPayload($seller));
    }

    public function mineSave(Request $request)
    {
        $seller = $this->ownSeller();
        if (!$seller) {
            return CommonHelper::responseError('unauthorized_access_2');
        }
        if ($error = Docs::validate($request)) {
            return CommonHelper::responseError($error);
        }
        Docs::saveSeller((int) $seller->id, $request);
        return CommonHelper::responseSuccessWithData('invoice_settings_saved_successfully', $this->sellerPayload($seller));
    }

    public function mineReset()
    {
        $seller = $this->ownSeller();
        if (!$seller) {
            return CommonHelper::responseError('unauthorized_access_2');
        }
        Docs::copyAdminDefaultsToSeller((int) $seller->id, true);
        return CommonHelper::responseSuccessWithData('invoice_settings_reset_to_admin_defaults', $this->sellerPayload($seller));
    }

    public function minePreview(Request $request)
    {
        $seller = $this->ownSeller();
        if (!$seller) {
            return CommonHelper::responseError('unauthorized_access_2');
        }
        return $this->renderPreview($request, Docs::sellerRaw((int) $seller->id), (int) $seller->id);
    }

    // ----- helpers ---------------------------------------------------------------------------------------------------

    private function renderPreview(Request $request, array $saved, ?int $sellerId)
    {
        $doc = in_array($request->input('doc'), ['receipt', 'pos', 'return'], true) ? $request->input('doc') : 'invoice';
        $mode = $request->input('mode') === 'pdf' ? 'pdf' : 'html';
        try {
            $config = Docs::previewConfig($request, $saved, $sellerId);
            // Admin page: the business tax ID label / tax column heading typed but not saved yet.
            $extra = [];
            foreach (['business_tax_id_label' => 'biz_label_preview', 'invoice_tax_column_label' => 'tax_head_preview'] as $input => $key) {
                if ($request->has($input)) {
                    $extra[$key] = mb_substr(trim(strip_tags((string) $request->input($input))), 0, 30);
                }
            }
            $result = Docs::preview($doc, $config, $sellerId, $mode, $extra);
        } catch (\Throwable $e) {
            return CommonHelper::responseException($e, 'Invoice settings preview');
        }
        return $mode === 'pdf' ? $result : CommonHelper::responseWithData($result);
    }

    private function sellerPayload(Seller $seller): array
    {
        $payload = Docs::payload(Docs::sellerRaw((int) $seller->id), (int) $seller->id);
        $payload['seller'] = [
            'id' => (int) $seller->id,
            'name' => $seller->getAttributeValue('name'),
            'store_name' => $seller->getAttributeValue('store_name'),
            'uses_own_fleet' => $seller->usesOwnFleet(),
        ];
        return $payload;
    }

    private function sellerForAdmin($id): ?Seller
    {
        if ($this->isSellerOrRider() || !is_numeric($id)) {
            return null;
        }
        return Seller::withoutGlobalScopes()->whereNull('deleted_at')->find((int) $id);
    }

    private function ownSeller(): ?Seller
    {
        $user = auth()->user();
        if ((int) ($user->role_id ?? 0) !== Role::$roleSeller) {
            return null;
        }
        return $user->seller;
    }

    private function isSellerOrRider(): bool
    {
        return in_array((int) (auth()->user()->role_id ?? 0), [Role::$roleSeller, Role::$roleDeliveryBoy], true);
    }
}
