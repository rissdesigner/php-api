<?php

namespace Tests\Unit;

use App\Enums\DiscountType;
use App\Enums\TaxType;
use App\Services\DocumentTotalsCalculator;
use PHPUnit\Framework\TestCase;

class DocumentTotalsCalculatorTest extends TestCase
{
    public function test_percentage_line_discount_is_applied_before_tax(): void
    {
        $totals = (new DocumentTotalsCalculator)->calculate([
            [
                'quantity' => 1,
                'unit_price' => '10000',
                'discount' => 10,
                'discount_type' => DiscountType::Percentage->value,
                'taxes' => [
                    ['rate' => 16, 'type' => TaxType::Percentage->value],
                ],
            ],
        ]);

        $this->assertSame('10000.00', $totals['subtotal']);
        $this->assertSame('1000.00', $totals['discount']);
        $this->assertSame('1440.00', $totals['tax']);
        $this->assertSame('10440.00', $totals['total']);
    }

    public function test_discount_is_the_sum_of_each_line_discount(): void
    {
        $totals = (new DocumentTotalsCalculator)->calculate([
            [
                'quantity' => 2,
                'unit_price' => '100',
                'discount' => '15',
                'discount_type' => DiscountType::Fixed->value,
            ],
            [
                'quantity' => 4,
                'unit_price' => '50',
                'discount' => '10',
                'discount_type' => DiscountType::Percentage->value,
            ],
            [
                'quantity' => 1,
                'unit_price' => '80',
                'discount' => 0,
                'discount_type' => DiscountType::Fixed->value,
            ],
        ]);

        $this->assertSame('15.00', $totals['items'][0]['discount']);
        $this->assertSame('20.00', $totals['items'][1]['discount']);
        $this->assertSame('0.00', $totals['items'][2]['discount']);
        $this->assertSame('35.00', $totals['discount']);
        $this->assertSame('480.00', $totals['subtotal']);
        $this->assertSame('445.00', $totals['total']);
    }
}
