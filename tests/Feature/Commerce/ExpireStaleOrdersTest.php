<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\PurchaseFlow;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('orders:expire-stale cancels expired pending orders and fails initiated payments while preserving active and paid orders', function () {
    $buyer = User::factory()->create();

    $expiredOrder = new Order([
        'billing_name' => $buyer->name,
        'billing_email' => $buyer->email,
    ]);
    $expiredOrder->order_number = 'ORD-EXPIRED-001';
    $expiredOrder->invoice_number = 'INV-EXPIRED-001';
    $expiredOrder->user_id = $buyer->id;
    $expiredOrder->status = OrderStatus::Pending;
    $expiredOrder->purchase_flow = PurchaseFlow::PayLater;
    $expiredOrder->currency = 'USD';
    $expiredOrder->subtotal_cents = 4900;
    $expiredOrder->total_cents = 4900;
    $expiredOrder->expires_at = now()->subHour();
    $expiredOrder->save();

    $stalePayment = new Payment;
    $stalePayment->order_id = $expiredOrder->id;
    $stalePayment->gateway_driver = 'stripe';
    $stalePayment->mode = 'live';
    $stalePayment->status = PaymentStatus::Initiated;
    $stalePayment->amount_cents = 4900;
    $stalePayment->currency = 'USD';
    $stalePayment->idempotency_key = 'idem-expired-001';
    $stalePayment->save();

    $activeOrder = new Order([
        'billing_name' => $buyer->name,
        'billing_email' => $buyer->email,
    ]);
    $activeOrder->order_number = 'ORD-ACTIVE-002';
    $activeOrder->invoice_number = 'INV-ACTIVE-002';
    $activeOrder->user_id = $buyer->id;
    $activeOrder->status = OrderStatus::Pending;
    $activeOrder->purchase_flow = PurchaseFlow::PayLater;
    $activeOrder->currency = 'USD';
    $activeOrder->subtotal_cents = 4900;
    $activeOrder->total_cents = 4900;
    $activeOrder->expires_at = now()->addDays(5);
    $activeOrder->save();

    $paidOrder = new Order([
        'billing_name' => $buyer->name,
        'billing_email' => $buyer->email,
    ]);
    $paidOrder->order_number = 'ORD-PAID-003';
    $paidOrder->invoice_number = 'INV-PAID-003';
    $paidOrder->user_id = $buyer->id;
    $paidOrder->status = OrderStatus::Paid;
    $paidOrder->purchase_flow = PurchaseFlow::Direct;
    $paidOrder->currency = 'USD';
    $paidOrder->subtotal_cents = 4900;
    $paidOrder->total_cents = 4900;
    $paidOrder->paid_at = now()->subDays(2);
    $paidOrder->expires_at = now()->subDay();
    $paidOrder->save();

    $this->artisan('orders:expire-stale')
        ->expectsOutputToContain('Expired 1 pending order(s) and marked 1 stale payment(s) as failed.')
        ->assertSuccessful();

    expect($expiredOrder->fresh()?->status)->toBe(OrderStatus::Cancelled)
        ->and($expiredOrder->fresh()?->cancelled_at)->not->toBeNull()
        ->and($stalePayment->fresh()?->status)->toBe(PaymentStatus::Failed)
        ->and($stalePayment->fresh()?->failure_reason)->toBe('Order expired before payment was completed.')
        ->and($activeOrder->fresh()?->status)->toBe(OrderStatus::Pending)
        ->and($paidOrder->fresh()?->status)->toBe(OrderStatus::Paid);
});
