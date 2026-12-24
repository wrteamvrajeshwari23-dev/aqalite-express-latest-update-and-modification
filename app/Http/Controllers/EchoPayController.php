<?php

namespace App\Http\Controllers;

use App\Helpers\CommonHelper;
use App\Models\EchoPayPayment;
use App\Models\Setting;
use App\Services\EchoPay\EchoPayService;
use App\Services\PaymentGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class EchoPayController extends Controller
{
    public function __construct(private EchoPayService $echoPay) {}

    /** Where EchoPay sends the payer. The URL proves nothing; the status is read from EchoPay. */
    public function handleReturn(Request $request)
    {
        $nonce = (string) $request->query('n');
        $website = trim((string) Setting::get_value('website_url'));

        if ($nonce === '' || !PaymentGuard::validRedirectSignature('echopay-' . $nonce, (string) $request->query('sig'))) {
            return redirect($website !== '' ? $website : '/');
        }

        $payment = EchoPayPayment::where('link_id', (string) Cache::get('echopay_nonce:' . $nonce))->first();
        $status = $payment ? $this->safeSync($payment) : 'PENDING';
        $result = $status === 'SUCCESS' ? 'success' : ($status === 'FAILED' ? 'failed' : 'pending');

        if ($website !== '' && $payment) {
            return redirect($website . '/web-payment-status?status=' . $result . '&type=' . $payment->type . '&payment_method=EchoPay&order_id=' . $payment->ref_id);
        }
        // Apps close their web view on this URL and then call echopay/status.
        return response('Payment ' . $result . '. You can return to the app.');
    }

    /** Customer app / website: status of one of my own payment links. */
    public function status(Request $request)
    {
        $payment = EchoPayPayment::where('link_id', (string) $request->input('link_id'))
            ->where('user_id', auth()->id())->first();
        if (!$payment) {
            return CommonHelper::responseError('transaction_not_found');
        }
        $status = $this->safeSync($payment);

        return CommonHelper::responseWithData([
            'status' => $status,
            'type' => $payment->type,
            'order_id' => $payment->type === 'order' ? (int) $payment->ref_id : 0,
        ]);
    }

    private function safeSync(EchoPayPayment $payment): string
    {
        try {
            return $this->echoPay->sync($payment);
        } catch (\Throwable $e) {
            Log::error('EchoPay sync failed: ' . $e->getMessage(), ['link' => $payment->link_id]);
            return 'PENDING';
        }
    }
}
