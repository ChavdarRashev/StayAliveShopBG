<?php

declare(strict_types=1);

namespace Rashev\CommercePHP\Model;

use LogicException;
use PDO;

/**
 * Shipping tariff of one country (table `shipping_countries`).
 * Countries are never added or deleted by the application, only edited.
 * The country code and names are read only.
 */
class ShippingCountry_CC
{
    private readonly PDO $pdo;
    private bool $loaded = false;

    private int $id;
    private string $countryCode;
    private string $countryNameBg;
    private string $countryNameEn;
    // Money and rates are DECIMAL columns, kept as strings (no float rounding); null = unknown
    private ?string $shippingPrice;
    private ?string $additionalFee;
    private ?string $additionalFeeDescription;
    private ?string $exportCustomsFee;
    private ?string $deliveryDays;
    private ?string $courier;
    private ?string $freeShippingThreshold;
    private ?string $vatRate;
    private bool $isEu;
    private bool $isActive;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * All countries, the cheapest delivery first; countries without a price are last.
     */
    public function getAll_CC(): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM shipping_countries
             ORDER BY shipping_price IS NULL, shipping_price, additional_fee, country_name_bg'
        );
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Countries we deliver to, ordered by English name.
     *
     * @return self[]
     */
    public function getActive_CC(): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM shipping_countries
             WHERE is_active = 1 AND shipping_price IS NOT NULL
             ORDER BY country_name_en'
        );
        $stmt->execute();

        $countries = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $country = new self($this->pdo);
            $country->hydrate_CC($row);
            $countries[] = $country;
        }

        return $countries;
    }

    public function loadById_CC(int $id): bool
    {
        $stmt = $this->pdo->prepare('SELECT * FROM shipping_countries WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            $this->loaded = false;

            return false;
        }
        $this->hydrate_CC($row);

        return true;
    }

    public function getId_CC(): int
    {
        $this->requireLoaded();

        return $this->id;
    }

    public function getCode_CC(): string
    {
        $this->requireLoaded();

        return $this->countryCode;
    }

    public function getNameBg_CC(): string
    {
        $this->requireLoaded();

        return $this->countryNameBg;
    }

    public function getNameEn_CC(): string
    {
        $this->requireLoaded();

        return $this->countryNameEn;
    }

    public function getShippingPrice_CC(): ?string
    {
        $this->requireLoaded();

        return $this->shippingPrice;
    }

    public function getAdditionalFee_CC(): ?string
    {
        $this->requireLoaded();

        return $this->additionalFee;
    }

    public function getAdditionalFeeDescription_CC(): ?string
    {
        $this->requireLoaded();

        return $this->additionalFeeDescription;
    }

    public function getExportCustomsFee_CC(): ?string
    {
        $this->requireLoaded();

        return $this->exportCustomsFee;
    }

    public function getDeliveryDays_CC(): ?string
    {
        $this->requireLoaded();

        return $this->deliveryDays;
    }

    public function getCourier_CC(): ?string
    {
        $this->requireLoaded();

        return $this->courier;
    }

    public function getFreeShippingThreshold_CC(): ?string
    {
        $this->requireLoaded();

        return $this->freeShippingThreshold;
    }

    public function getVatRate_CC(): ?string
    {
        $this->requireLoaded();

        return $this->vatRate;
    }

    public function isEu_CC(): bool
    {
        $this->requireLoaded();

        return $this->isEu;
    }

    public function isActive_CC(): bool
    {
        $this->requireLoaded();

        return $this->isActive;
    }

    /**
     * Total delivery cost in EUR: price + additional fee + export customs fee (unknown fees are not added).
     * An order ABOVE the free shipping threshold pays nothing. Returns null when the country has no tariff.
     * Whether delivery to the country is allowed (isActive_CC) is checked by the caller.
     */
    public function getTotalShippingCost_CC(string $orderSubtotal): ?string
    {
        $this->requireLoaded();

        if ($this->shippingPrice === null) {
            return null;
        }

        // Integer cents, so there are no float rounding errors
        $cents = static fn (?string $amount): int => (int) round((float) $amount * 100);

        if ($this->freeShippingThreshold !== null && $cents($orderSubtotal) > $cents($this->freeShippingThreshold)) {
            return '0.00';
        }

        $total = $cents($this->shippingPrice) + $cents($this->additionalFee) + $cents($this->exportCustomsFee);

        return number_format($total / 100, 2, '.', '');
    }

    /**
     * Saves the editable columns. The values must already be validated; null = unknown.
     */
    public function update_CC(array $data): void
    {
        $this->requireLoaded();

        $stmt = $this->pdo->prepare(
            'UPDATE shipping_countries SET
                shipping_price = :shipping_price,
                additional_fee = :additional_fee,
                additional_fee_description = :additional_fee_description,
                export_customs_fee = :export_customs_fee,
                delivery_days = :delivery_days,
                courier = :courier,
                free_shipping_threshold = :free_shipping_threshold,
                vat_rate = :vat_rate,
                is_eu = :is_eu,
                is_active = :is_active
             WHERE id = :id'
        );
        $stmt->execute([
            'shipping_price' => $data['shipping_price'],
            'additional_fee' => $data['additional_fee'],
            'additional_fee_description' => $data['additional_fee_description'],
            'export_customs_fee' => $data['export_customs_fee'],
            'delivery_days' => $data['delivery_days'],
            'courier' => $data['courier'],
            'free_shipping_threshold' => $data['free_shipping_threshold'],
            'vat_rate' => $data['vat_rate'],
            'is_eu' => $data['is_eu'],
            'is_active' => $data['is_active'],
            'id' => $this->id,
        ]);
        $this->loadById_CC($this->id);
    }

    private function hydrate_CC(array $row): void
    {
        $this->id = (int) $row['id'];
        $this->countryCode = $row['country_code'];
        $this->countryNameBg = $row['country_name_bg'];
        $this->countryNameEn = $row['country_name_en'];
        $this->shippingPrice = $row['shipping_price'];
        $this->additionalFee = $row['additional_fee'];
        $this->additionalFeeDescription = $row['additional_fee_description'];
        $this->exportCustomsFee = $row['export_customs_fee'];
        $this->deliveryDays = $row['delivery_days'];
        $this->courier = $row['courier'];
        $this->freeShippingThreshold = $row['free_shipping_threshold'];
        $this->vatRate = $row['vat_rate'];
        $this->isEu = (bool) $row['is_eu'];
        $this->isActive = (bool) $row['is_active'];
        $this->loaded = true;
    }

    private function requireLoaded(): void
    {
        if (!$this->loaded) {
            throw new LogicException('ShippingCountry_CC is not loaded.');
        }
    }
}
