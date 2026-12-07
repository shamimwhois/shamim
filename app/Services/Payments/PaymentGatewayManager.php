<?php

namespace App\Services\Payments;

use App\Models\PaymentGateway;
use App\Services\Payments\Drivers\BinancePayDriver;
use App\Services\Payments\Drivers\BkashDriver;
use App\Services\Payments\Drivers\CryptoGatewayDriver;
use App\Services\Payments\Drivers\ManualVerificationDriver;
use App\Services\Payments\Drivers\NagadDriver;
use App\Services\Payments\Drivers\SslCommerzDriver;
use App\Services\Payments\Drivers\StripeDriver;
use Illuminate\Database\Eloquent\Collection;
use InvalidArgumentException;

class PaymentGatewayManager
{
    /** @var array<string, PaymentGatewayDriver> */
    private array $drivers;

    public function __construct(
        StripeDriver $stripe,
        BinancePayDriver $binance,
        CryptoGatewayDriver $crypto,
        SslCommerzDriver $sslCommerz,
        BkashDriver $bkash,
        NagadDriver $nagad,
        ManualVerificationDriver $manual,
    ) {
        $this->drivers = [
            $stripe->driver() => $stripe,
            $binance->driver() => $binance,
            $crypto->driver() => $crypto,
            $sslCommerz->driver() => $sslCommerz,
            $bkash->driver() => $bkash,
            $nagad->driver() => $nagad,
            $manual->driver() => $manual,
        ];
    }

    public function hasDriver(string $name): bool
    {
        return isset($this->drivers[$name]);
    }

    public function driver(string $name): PaymentGatewayDriver
    {
        if (! isset($this->drivers[$name])) {
            throw new InvalidArgumentException("Unsupported payment gateway driver [{$name}].");
        }

        return $this->drivers[$name];
    }

    /**
     * Check whether a gateway has a registered driver and passes every
     * credential/configuration readiness requirement.
     */
    public function isReady(PaymentGateway $gateway): bool
    {
        if (! isset($this->drivers[$gateway->driver])) {
            return false;
        }

        return $this->drivers[$gateway->driver]->readinessErrors($gateway) === [];
    }

    /**
     * Return readiness validation errors for a single gateway.
     *
     * @return list<string>
     */
    public function readinessErrors(PaymentGateway $gateway): array
    {
        if (! isset($this->drivers[$gateway->driver])) {
            return ["Unsupported payment gateway driver [{$gateway->driver}]."];
        }

        return $this->drivers[$gateway->driver]->readinessErrors($gateway);
    }

    /**
     * Enabled AND fully configured gateways eligible for the given currency.
     *
     * Unconfigured gateways are never exposed at checkout even if toggled
     * directly in the database.
     *
     * @return Collection<int, PaymentGateway>
     */
    public function availableForCurrency(string $currency): Collection
    {
        return PaymentGateway::query()
            ->enabled()
            ->get()
            ->filter(fn (PaymentGateway $gateway): bool => $gateway->supportsCurrency($currency) && $this->isReady($gateway))
            ->values();
    }

    /**
     * Evaluate configuration readiness across all registered gateways.
     *
     * @param  Collection<int, PaymentGateway>|null  $gateways
     * @return array<string, list<string>>
     */
    public function readinessReport(?Collection $gateways = null): array
    {
        $report = [];
        $list = $gateways ?? PaymentGateway::query()->orderBy('sort_order')->get();

        foreach ($list as $gateway) {
            if (! isset($this->drivers[$gateway->driver])) {
                continue;
            }

            $report[$gateway->driver] = $this->drivers[$gateway->driver]->readinessErrors($gateway);
        }

        return $report;
    }
}
