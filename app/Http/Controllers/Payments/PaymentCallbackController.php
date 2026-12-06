<?php

namespace App\Http\Controllers\Payments;

use App\Actions\Commerce\ProcessPaymentWebhook;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Handles browser redirect callbacks from hosted Bangladesh MFS gateways
 * (bKash Tokenized Checkout and Nagad Checkout).
 *
 * Never trusts query-string status flags alone and never discloses order
 * numbers in redirects to unauthenticated or non-owner callers.
 */
class PaymentCallbackController extends Controller
{
    public function __invoke(
        Request $request,
        string $driver,
        ProcessPaymentWebhook $processor,
    ): RedirectResponse {
        abort_unless(in_array($driver, ['bkash', 'nagad'], true), 404);

        $outcome = $processor->handle($request, $driver);
        $isOwner = $outcome->order !== null
            && auth()->check()
            && auth()->id() === $outcome->order->user_id;

        if ($isOwner) {
            if ($outcome->httpStatus === 200 && $outcome->order->isPaid()) {
                return redirect()
                    ->route('orders.invoice', $outcome->order)
                    ->with('status', __('Payment verified! Your license and release download are ready.'));
            }

            if ($outcome->action === 'cancel') {
                return redirect()
                    ->route('checkout.order', $outcome->order)
                    ->with('error', __('Payment was cancelled. You can retry whenever you are ready.'));
            }

            return redirect()
                ->route('checkout.order', $outcome->order)
                ->with('error', $outcome->message ?? __('Payment verification did not complete. Please retry or contact support.'));
        }

        if ($outcome->httpStatus === 200 && $outcome->order?->isPaid()) {
            return redirect()
                ->route('dashboard.orders')
                ->with('status', __('Payment received. Sign in to view your invoice and download your license.'));
        }

        return redirect()
            ->route('dashboard.orders')
            ->with('error', __('Payment callback could not be matched to an active checkout session.'));
    }
}
