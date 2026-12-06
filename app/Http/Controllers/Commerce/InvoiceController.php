<?php

namespace App\Http\Controllers\Commerce;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\SiteSettings;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class InvoiceController extends Controller
{
    public function show(Order $order, SiteSettings $settings): View
    {
        Gate::authorize('view', $order);

        $order->load(['items.product', 'payments', 'entitlements.product', 'buyer']);

        return view('pages.commerce.invoice', [
            'order' => $order,
            'seller' => $order->billing_snapshot ?? $settings->invoiceBillingProfile(),
            'brandName' => $settings->brandName(),
            'isDownload' => false,
        ]);
    }

    public function download(Order $order, SiteSettings $settings): Response
    {
        Gate::authorize('view', $order);

        $order->load(['items.product', 'payments', 'entitlements.product', 'buyer']);

        $html = view('pages.commerce.invoice', [
            'order' => $order,
            'seller' => $order->billing_snapshot ?? $settings->invoiceBillingProfile(),
            'brandName' => $settings->brandName(),
            'isDownload' => true,
        ])->render();

        $filename = preg_replace('/[^A-Za-z0-9\-_]/', '', $order->invoice_number) ?: 'invoice';

        return response($html, 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'.html"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
