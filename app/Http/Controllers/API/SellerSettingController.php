<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Services\InvoiceSettingsService;
use Illuminate\Http\Request;

/**
 * Old "Thermal print settings" endpoints (GET /api/seller/seller/thermal-settings, POST .../save), kept for the seller
 * app. The panel page is gone: the values now live in the seller's POS invoice settings (pos_paper_width, pos_logo),
 * edited in Invoice & Receipt settings > POS Invoice. Request and response keys are unchanged; the sellers columns
 * invoice_logo / thermal_paper_width are kept in step for older readers.
 */
class SellerSettingController extends Controller
{
    public function getThermalSettings()
    {
        $seller = auth()->user()->seller;
        if (!$seller) {
            return CommonHelper::responseError('unauthorized_access_2');
        }
        $raw = InvoiceSettingsService::sellerRaw((int) $seller->id);
        $logo = (string) ($raw['pos_logo'] ?? '');

        return CommonHelper::responseWithData([
            'invoice_logo' => $logo !== '' ? $logo : null,
            // Width of the chosen POS paper (a roll, a sheet or a custom size), in mm as before.
            'thermal_paper_width' => (int) round(InvoiceSettingsService::paperWidthMm(InvoiceSettingsService::POS_SIZES,
                InvoiceSettingsService::posPaperSize($raw), ['custom_width' => (float) ($raw['pos_custom_width'] ?? 80)])),
        ]);
    }

    public function saveThermalSettings(Request $request)
    {
        try {
            $seller = auth()->user()->seller;
            if (!$seller) {
                return CommonHelper::responseError('unauthorized_access_2');
            }
            $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
                'invoice_logo' => $request->hasFile('invoice_logo') ? 'image|mimes:jpeg,jpg,png,gif,webp|max:2048' : 'nullable',
                'thermal_paper_width' => 'nullable|in:' . implode(',', InvoiceSettingsService::POS_WIDTHS),
            ]);
            if ($validator->fails()) {
                return CommonHelper::responseError($validator->errors()->first());
            }

            // Map the old field names onto the POS settings and save through the same code as the settings page.
            $mapped = new Request();
            $mapped->setMethod('POST');
            if ($request->has('thermal_paper_width')) {
                $mapped->request->set('pos_paper_width', (int) $request->input('thermal_paper_width'));
                $mapped->request->set('pos_paper_size', 'thermal_' . (int) $request->input('thermal_paper_width'));
            }
            if ($request->hasFile('invoice_logo')) {
                $mapped->files->set('pos_logo', $request->file('invoice_logo'));
            }
            $oldLogo = (string) (InvoiceSettingsService::sellerRaw((int) $seller->id)['pos_logo'] ?? '');
            InvoiceSettingsService::saveSeller((int) $seller->id, $mapped);

            $raw = InvoiceSettingsService::sellerRaw((int) $seller->id);
            $seller->thermal_paper_width = (int) $raw['pos_paper_width'];
            $seller->invoice_logo = $raw['pos_logo'] !== '' ? $raw['pos_logo'] : $seller->invoice_logo;
            $seller->save();
            if ($request->hasFile('invoice_logo') && $oldLogo !== '') {
                // The column pointed at the old file too; now that it moved on, the old file can go.
                \App\Services\MediaUsageService::deleteReplaced($oldLogo, $seller->invoice_logo);
            }

            return CommonHelper::responseSuccess('thermal_print_settings_saved_successfully');
        } catch (\Exception $e) {
            return CommonHelper::responseError('something_went_wrong');
        }
    }
}
