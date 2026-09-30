<?php

namespace Database\Seeders;

use App\Models\ContactOrigin;
use App\Models\Country;
use App\Models\Currency;
use App\Models\LostReason;
use App\Models\PaymentMethod;
use App\Models\Tag;
use App\Models\Tax;
use Illuminate\Database\Seeder;

class CrmCatalogSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->currencies() as $currency) {
            Currency::query()->updateOrCreate(
                ['slug' => $currency['slug']],
                ['name' => $currency['name'], 'rate' => $currency['rate']]
            );
        }

        Country::query()->where('code', 'MX')->update([
            'currency_id' => Currency::query()->where('slug', 'MXN')->value('id'),
        ]);
        Country::query()->where('code', 'US')->update([
            'currency_id' => Currency::query()->where('slug', 'USD')->value('id'),
        ]);

        foreach ($this->contactOrigins() as $origin) {
            ContactOrigin::query()->updateOrCreate(
                ['code' => $origin['code']],
                ['name' => $origin['name'], 'name_spanish' => $origin['name_spanish']]
            );
        }

        foreach ($this->lostReasons() as $reason) {
            LostReason::query()->updateOrCreate(
                ['code' => $reason['code']],
                ['name' => $reason['name'], 'name_spanish' => $reason['name_spanish']]
            );
        }

        foreach ($this->paymentMethods() as $method) {
            PaymentMethod::query()->updateOrCreate(
                ['slug' => $method['slug']],
                ['name' => $method['name'], 'name_spanish' => $method['name_spanish']]
            );
        }

        $mexicoId = Country::query()->where('code', 'MX')->value('id');

        foreach ($this->taxes($mexicoId) as $tax) {
            Tax::query()->updateOrCreate(
                ['slug' => $tax['slug']],
                [
                    'name' => $tax['name'],
                    'name_spanish' => $tax['name_spanish'],
                    'description' => $tax['description'],
                    'type' => $tax['type'],
                    'rate' => $tax['rate'],
                    'country_id' => $tax['country_id'],
                ]
            );
        }

        foreach ($this->tags() as $tag) {
            Tag::query()->updateOrCreate(
                ['name' => $tag['name'], 'type' => $tag['type']],
                ['name_spanish' => $tag['name_spanish']]
            );
        }
    }

    /**
     * @return list<array{slug: string, name: string, rate: string}>
     */
    private function currencies(): array
    {
        return [
            ['slug' => 'MXN', 'name' => 'PESO', 'rate' => '1.000000'],
            ['slug' => 'USD', 'name' => 'DOLAR', 'rate' => '17.500000'],
        ];
    }

    /**
     * @return list<array{code: string, name: string, name_spanish: string}>
     */
    private function contactOrigins(): array
    {
        return [
            ['code' => 'referral', 'name' => 'Referral', 'name_spanish' => 'Referido'],
            ['code' => 'web', 'name' => 'Web', 'name_spanish' => 'Web'],
            ['code' => 'event', 'name' => 'Event', 'name_spanish' => 'Evento'],
            ['code' => 'cold_call', 'name' => 'Cold call', 'name_spanish' => 'Llamada fría'],
            ['code' => 'campaign', 'name' => 'Campaign', 'name_spanish' => 'Campaña'],
            ['code' => 'initiative', 'name' => 'Initiative', 'name_spanish' => 'Iniciativa'],
            ['code' => 'other', 'name' => 'Other', 'name_spanish' => 'Otro'],
        ];
    }

    /**
     * @return list<array{code: string, name: string, name_spanish: string}>
     */
    private function lostReasons(): array
    {
        return [
            ['code' => 'price', 'name' => 'Price', 'name_spanish' => 'Precio'],
            ['code' => 'competition', 'name' => 'Competition', 'name_spanish' => 'Competencia'],
            ['code' => 'no_budget', 'name' => 'No budget', 'name_spanish' => 'Sin presupuesto'],
            ['code' => 'no_response', 'name' => 'No response', 'name_spanish' => 'Sin respuesta'],
            ['code' => 'timing', 'name' => 'Timing', 'name_spanish' => 'Tiempo'],
            ['code' => 'other', 'name' => 'Other', 'name_spanish' => 'Otro'],
        ];
    }

    /**
     * @return list<array{slug: string, name: string, name_spanish: string}>
     */
    private function paymentMethods(): array
    {
        return [
            ['slug' => 'transfer', 'name' => 'Transfer', 'name_spanish' => 'Transferencia'],
            ['slug' => 'cash', 'name' => 'Cash', 'name_spanish' => 'Efectivo'],
            ['slug' => 'card', 'name' => 'Card', 'name_spanish' => 'Tarjeta'],
            ['slug' => 'check', 'name' => 'Check', 'name_spanish' => 'Cheque'],
        ];
    }

    /**
     * @return list<array{slug: string, name: string, name_spanish: string, description: string, type: string, rate: string, country_id: int}>
     */
    private function taxes(int $countryId): array
    {
        return [
            [
                'slug' => 'iva_16',
                'name' => 'VAT 16%',
                'name_spanish' => 'IVA 16%',
                'description' => 'Standard VAT',
                'type' => 'percentage',
                'rate' => '16.0000',
                'country_id' => $countryId,
            ],
            [
                'slug' => 'iva_0',
                'name' => 'VAT 0%',
                'name_spanish' => 'IVA 0%',
                'description' => 'Zero VAT',
                'type' => 'percentage',
                'rate' => '0.0000',
                'country_id' => $countryId,
            ],
        ];
    }

    /**
     * @return list<array{name: string, name_spanish: string, type: string}>
     */
    private function tags(): array
    {
        return [
            ['name' => 'VIP', 'name_spanish' => 'VIP', 'type' => 'contact'],
            ['name' => 'Partner', 'name_spanish' => 'Socio', 'type' => 'contact'],
            ['name' => 'Hot lead', 'name_spanish' => 'Lead caliente', 'type' => 'opportunity'],
            ['name' => 'Enterprise', 'name_spanish' => 'Empresa', 'type' => 'opportunity'],
            ['name' => 'Hardware', 'name_spanish' => 'Hardware', 'type' => 'product'],
            ['name' => 'Consulting', 'name_spanish' => 'Consultoría', 'type' => 'product'],
        ];
    }
}
