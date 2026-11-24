<?php

namespace App\Services;

use App\Enums\DiscountType;
use App\Enums\TaxType;

class DocumentTotalsCalculator
{
    /**
     * @param  list<array{quantity: float|string, unit_price: float|string, discount: float|string, discount_type: string, taxes?: list<array{rate: float|string, type?: TaxType|string}>}>  $items
     * @return array{subtotal: string, discount: string, tax: string, total: string, items: list<array<string, mixed>>}
     */
    public function calculate(array $items): array
    {
        $lineResults = [];
        $subtotal = '0';
        $discount = '0';
        $tax = '0';

        foreach ($items as $index => $item) {
            $line = $this->calculateLine($item);
            $lineResults[$index] = $line;
            // Header subtotal is before discounts. Each line subtotal is the taxable base.
            $subtotal = bcadd($subtotal, bcadd($line['subtotal'], $line['discount'], 2), 2);
            $discount = bcadd($discount, $line['discount'], 2);
            $tax = bcadd($tax, $line['tax'], 2);
        }

        return [
            'subtotal' => $subtotal,
            'discount' => $discount,
            'tax' => $tax,
            'total' => bcadd(bcsub($subtotal, $discount, 2), $tax, 2),
            'items' => $lineResults,
        ];
    }

    /**
     * @param  array{quantity: float|string, unit_price: float|string, discount: float|string, discount_type: string, taxes?: list<array{rate: float|string, type?: TaxType|string}>}  $item
     * @return array{subtotal: string, discount: string, tax: string, total: string, taxes: list<array{base_amount: string, rate: string, tax_amount: string}>}
     */
    public function calculateLine(array $item): array
    {
        $base = bcmul((string) $item['quantity'], (string) $item['unit_price'], 2);
        $discountAmount = $this->discountAmount($base, $item['discount'], $item['discount_type']);
        $subtotal = bcsub($base, $discountAmount, 2);

        $lineTax = '0';
        $taxRows = [];

        foreach ($item['taxes'] ?? [] as $tax) {
            $rate = (string) $tax['rate'];
            $taxAmount = $this->taxAmount($subtotal, (string) $item['quantity'], $rate, $tax['type'] ?? TaxType::Percentage);
            $lineTax = bcadd($lineTax, $taxAmount, 2);
            $taxRows[] = [
                'base_amount' => $subtotal,
                'rate' => $rate,
                'tax_amount' => $taxAmount,
            ];
        }

        return [
            'subtotal' => $subtotal,
            'discount' => bcadd($discountAmount, '0', 2),
            'tax' => $lineTax,
            'total' => bcadd($subtotal, $lineTax, 2),
            'taxes' => $taxRows,
        ];
    }

    private function taxAmount(string $subtotal, string $quantity, string $rate, TaxType|string $type): string
    {
        $taxType = $type instanceof TaxType ? $type : TaxType::from($type);

        // A fixed tax is an amount per unit sold (e.g. a per-unit excise), so price and discounts do not change it.
        if ($taxType === TaxType::Fixed) {
            return bcmul($quantity, $rate, 2);
        }

        return bcmul($subtotal, bcdiv($rate, '100', 6), 2);
    }

    public function discountAmount(string|float $base, string|float $discount, DiscountType|string $type): string
    {
        $discount = (string) $discount;
        $base = (string) $base;

        if ($discount === '0' || $discount === '0.00') {
            return '0.00';
        }

        $discountType = $type instanceof DiscountType ? $type : DiscountType::from($type);

        if ($discountType === DiscountType::Percentage) {
            return bcmul($base, bcdiv($discount, '100', 6), 2);
        }

        return min($discount, $base);
    }
}
