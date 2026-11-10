<?php

namespace Database\Seeders;

use App\Enums\LogPriority;
use App\Enums\LogVisibility;
use App\Enums\ProductType;
use App\Models\Contact;
use App\Models\Currency;
use App\Models\LostReason;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\SaleLog;
use App\Models\Status;
use App\Models\Tag;
use App\Models\Tax;
use App\Models\User;
use App\Services\InvoiceService;
use App\Services\OpportunityService;
use App\Services\PaymentService;
use App\Services\QuoteService;
use Illuminate\Database\Seeder;

class CrmDemoSeeder extends Seeder
{
    /**
     * Contacts used for the hand-made scenarios; CrmBulkDemoSeeder starts after them.
     */
    public const CONTACTS = 12;

    public function run(): void
    {
        $actor = User::query()->where('role', 'admin')->first()
            ?? User::query()->first();

        if ($actor === null) {
            return;
        }

        $mxn = Currency::query()->where('slug', 'MXN')->firstOrFail();
        $iva16 = Tax::query()->where('slug', 'iva_16')->firstOrFail();
        $transfer = PaymentMethod::query()->where('slug', 'transfer')->firstOrFail();
        $lostPrice = LostReason::query()->where('code', 'price')->firstOrFail();

        $products = $this->seedProducts($mxn, $iva16, $actor);
        $contacts = Contact::query()->orderBy('id')->limit(self::CONTACTS)->get();

        if ($contacts->isEmpty()) {
            return;
        }

        $opportunityStatuses = Status::query()->where('type', 'opportunity')->orderBy('order')->get();

        $opportunities = app(OpportunityService::class);
        $quotes = app(QuoteService::class);
        $invoices = app(InvoiceService::class);
        $payments = app(PaymentService::class);

        $wonStatus = Status::query()->where('code', 'OPP_WON')->firstOrFail();
        $lostStatus = Status::query()->where('code', 'OPP_LOST')->firstOrFail();
        $draftQuote = Status::query()->where('code', 'QT_DRAFT')->firstOrFail();
        $sentQuote = Status::query()->where('code', 'QT_SENT')->firstOrFail();
        $issuedInvoice = Status::query()->where('code', 'INV_ISSUED')->firstOrFail();
        $paidInvoice = Status::query()->where('code', 'INV_PAID')->firstOrFail();
        $appliedPayment = Status::query()->where('code', 'PAY_APPLIED')->firstOrFail();

        $hotTag = Tag::query()->where('name', 'Hot lead')->where('type', 'opportunity')->first();

        $activeOpportunityStatuses = $opportunityStatuses->where('status', 'active')->values();

        foreach ($contacts->values() as $index => $contact) {
            $status = $activeOpportunityStatuses[$index % $activeOpportunityStatuses->count()];
            $user = $contact->user_id ? User::query()->find($contact->user_id) : $actor;

            $opportunity = $opportunities->create([
                'contact_id' => $contact->id,
                'name' => 'Opportunity for '.$contact->name,
                'description' => fake()->optional()->sentence(),
                'currency_id' => $mxn->id,
                'amount' => fake()->randomFloat(2, 5000, 50000),
                'score' => fake()->numberBetween(1, 5),
                'user_id' => $user?->id ?? $actor->id,
                'status_id' => $status->id,
                'expected_close_date' => now()->addDays(fake()->numberBetween(7, 90))->toDateString(),
            ], $actor);

            if ($hotTag !== null && $index % 2 === 0) {
                $opportunity->tags()->attach($hotTag->id);
            }

            if ($index === 0) {
                $opportunities->updateStatus($opportunity, [
                    'status_id' => $wonStatus->id,
                ], $actor);
            }

            if ($index === 1) {
                $opportunities->updateStatus($opportunity, [
                    'status_id' => $lostStatus->id,
                    'lost_reason_id' => $lostPrice->id,
                ], $actor);
            }

            $saleId = $opportunity->sale_id;
            $product = $products[$index % count($products)];

            if ($index < 8) {
                $quoteV1 = $quotes->create([
                    'contact_id' => $contact->id,
                    'sale_id' => $saleId,
                    'expiration_date' => now()->addDays(30)->toDateString(),
                    'status_id' => $draftQuote->id,
                    'currency_id' => $mxn->id,
                    'items' => [
                        ['product_id' => $product->id, 'quantity' => fake()->numberBetween(1, 5)],
                    ],
                ], $actor);

                if ($index < 3) {
                    $quotes->create([
                        'contact_id' => $contact->id,
                        'sale_id' => $saleId,
                        'parent_quote_id' => $quoteV1->id,
                        'expiration_date' => now()->addDays(45)->toDateString(),
                        'status_id' => $sentQuote->id,
                        'currency_id' => $mxn->id,
                        'items' => [
                            ['product_id' => $product->id, 'quantity' => fake()->numberBetween(1, 5)],
                        ],
                    ], $actor);
                }
            }

            if ($index < 5) {
                $invoice = $invoices->create([
                    'contact_id' => $contact->id,
                    'sale_id' => $saleId,
                    'quote_id' => $index < 3 ? ($quoteV1->id ?? null) : null,
                    'invoice_date' => now()->toDateString(),
                    'due_date' => now()->addDays(30)->toDateString(),
                    'status_id' => $index % 2 === 0 ? $paidInvoice->id : $issuedInvoice->id,
                    'currency_id' => $mxn->id,
                    'items' => [
                        ['product_id' => $product->id, 'quantity' => fake()->numberBetween(1, 3)],
                    ],
                ], $actor);

                if ($index % 2 === 0) {
                    $payments->create([
                        'invoice_id' => $invoice->id,
                        'contact_id' => $invoice->contact_id,
                        'status_id' => $appliedPayment->id,
                        'payment_date' => now()->toDateString(),
                        'amount' => $invoice->total,
                        'currency_id' => $mxn->id,
                        'payment_method_id' => $transfer->id,
                        'reference' => 'PAY-'.str_pad((string) ($index + 1), 4, '0', STR_PAD_LEFT),
                    ], $actor);
                }
            }

            if ($index === 0) {
                $parentLog = SaleLog::query()->create([
                    'sale_id' => $saleId,
                    'name' => 'Initial discovery call',
                    'type' => LogVisibility::Public->value,
                    'priority' => LogPriority::Medium->value,
                    'description' => 'Discussed requirements and timeline.',
                    'created_by' => $actor->id,
                ]);

                SaleLog::query()->create([
                    'sale_id' => $saleId,
                    'parent_id' => $parentLog->id,
                    'name' => 'Follow-up note',
                    'type' => LogVisibility::Public->value,
                    'priority' => LogPriority::Low->value,
                    'comment' => 'Client requested updated pricing.',
                    'created_by' => $actor->id,
                ]);

                SaleLog::query()->create([
                    'sale_id' => $saleId,
                    'name' => 'Internal margin review',
                    'type' => LogVisibility::Private->value,
                    'priority' => LogPriority::High->value,
                    'score' => 4,
                    'comment' => 'Margin looks healthy at current pricing.',
                    'created_by' => $actor->id,
                ]);
            }
        }
    }

    /**
     * @return list<Product>
     */
    private function seedProducts(Currency $currency, Tax $tax, User $actor): array
    {
        $products = [];
        $definitions = [
            ['name' => 'CRM License', 'slug' => 'crm-license', 'type' => ProductType::Product, 'price' => 12000],
            ['name' => 'Implementation', 'slug' => 'implementation', 'type' => ProductType::Service, 'price' => 25000],
            ['name' => 'Support Plan', 'slug' => 'support-plan', 'type' => ProductType::Service, 'price' => 8000],
            ['name' => 'Training', 'slug' => 'training', 'type' => ProductType::Service, 'price' => 6000],
            ['name' => 'Analytics Module', 'slug' => 'analytics-module', 'type' => ProductType::Product, 'price' => 15000],
            ['name' => 'API Access', 'slug' => 'api-access', 'type' => ProductType::Product, 'price' => 5000],
            ['name' => 'Custom Integration', 'slug' => 'custom-integration', 'type' => ProductType::Service, 'price' => 30000],
            ['name' => 'Data Migration', 'slug' => 'data-migration', 'type' => ProductType::Service, 'price' => 18000],
            ['name' => 'Security Audit', 'slug' => 'security-audit', 'type' => ProductType::Service, 'price' => 22000],
            ['name' => 'Mobile App', 'slug' => 'mobile-app', 'type' => ProductType::Product, 'price' => 35000],
            ['name' => 'Reporting Pack', 'slug' => 'reporting-pack', 'type' => ProductType::Product, 'price' => 9000],
            ['name' => 'Onboarding', 'slug' => 'onboarding', 'type' => ProductType::Service, 'price' => 7000],
        ];

        $hardwareTag = Tag::query()->where('name', 'Hardware')->where('type', 'product')->first();

        foreach ($definitions as $definition) {
            $product = Product::query()->updateOrCreate(
                ['slug' => $definition['slug']],
                [
                    'type' => $definition['type']->value,
                    'name' => $definition['name'],
                    'description' => fake()->sentence(),
                    'currency_id' => $currency->id,
                    'price_unit' => $definition['price'],
                ]
            );

            $product->taxes()->syncWithoutDetaching([$tax->id]);

            if ($hardwareTag !== null && $definition['type'] === ProductType::Product) {
                $product->tags()->syncWithoutDetaching([$hardwareTag->id]);
            }

            $products[] = $product;
        }

        Tag::query()->whereNull('created_by')->update(['created_by' => $actor->id]);
        PaymentMethod::query()->whereNull('created_by')->update(['created_by' => $actor->id]);

        return $products;
    }
}
