<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\PermissionGroup;
use App\Models\PermissionRoute;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Database\Seeder;

class PermissionCatalogSeeder extends Seeder
{
    public function run(): void
    {
        $keptRouteIds = [];

        foreach ($this->tree() as $group) {
            $this->syncGroup($group, null, $keptRouteIds);
        }

        PermissionRoute::query()->whereNotIn('id', $keptRouteIds ?: [0])->delete();
        Permission::query()->where('slug', 'GET_COUNTRIES')->delete();
        $this->syncAdminProfile();
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<int>  $keptRouteIds
     */
    private function syncGroup(array $data, ?int $parentId, array &$keptRouteIds): void
    {
        $group = PermissionGroup::query()->updateOrCreate(
            ['slug' => $data['slug']],
            [
                'parent_id' => $parentId,
                'name' => $data['name'],
                'name_es' => $data['name_es'],
                'sort_order' => $data['sort_order'],
            ]
        );

        foreach ($data['permissions'] ?? [] as $permission) {
            $this->syncPermission($group->id, $permission, $keptRouteIds);
        }

        foreach ($data['children'] ?? [] as $child) {
            $this->syncGroup($child, $group->id, $keptRouteIds);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<int>  $keptRouteIds
     */
    private function syncPermission(int $groupId, array $data, array &$keptRouteIds): void
    {
        $permission = Permission::query()->updateOrCreate(
            ['slug' => $data['slug']],
            [
                'permission_group_id' => $groupId,
                'name' => $data['name'],
                'name_es' => $data['name_es'],
                'description' => $data['description'],
                'description_es' => $data['description_es'],
                'sort_order' => $data['sort_order'],
            ]
        );

        foreach ($data['routes'] as $route) {
            $record = PermissionRoute::query()->updateOrCreate(
                [
                    'permission_id' => $permission->id,
                    'method' => $route['method'],
                    'uri' => $route['uri'],
                ],
                [
                    'skip_if_self' => $route['skip_if_self'] ?? false,
                ]
            );
            $keptRouteIds[] = $record->id;
        }
    }

    private function syncAdminProfile(): void
    {
        $profile = Profile::query()->updateOrCreate(
            ['slug' => Profile::ADMIN_SLUG],
            [
                'name' => 'Admin',
                'description' => 'Full access to all catalog permissions.',
            ]
        );

        $profile->permissions()->sync(Permission::query()->pluck('id'));

        User::query()->where('role', 'admin')->each(function (User $user) use ($profile): void {
            $user->profiles()->syncWithoutDetaching([$profile->id]);
        });
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function tree(): array
    {
        return [
            $this->catalogsGroup(),
            $this->contactsGroup(),
            $this->opportunitiesGroup(),
            $this->quotesGroup(),
            $this->invoicesGroup(),
            $this->paymentsGroup(),
            $this->eventsGroup(),
            $this->usersGroup(),
            $this->administrationGroup(),
            $this->salesGoalsGroup(),
            $this->dashboardGroup(),
            $this->assistantGroup(),
            $this->emailsGroup(),
            $this->reportsGroup(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function catalogsGroup(): array
    {
        return [
            'slug' => 'catalogs',
            'name' => 'Catalogs',
            'name_es' => 'Catálogos',
            'sort_order' => 1,
            'permissions' => [
                $this->permission(
                    'MANAGE_PRODUCTS',
                    'Manage products',
                    'Administrar productos',
                    'Create, view, update and delete products.',
                    'Crear, consultar, editar y eliminar productos.',
                    1,
                    [
                        $this->route('GET', 'products'),
                        $this->route('GET', 'product/{product}'),
                        $this->route('POST', 'product'),
                        $this->route('PUT', 'product/{product}'),
                        $this->route('DELETE', 'product/{product}'),
                        $this->route('GET', 'tags'),
                        $this->route('GET', 'catalogs/currencies'),
                        $this->route('GET', 'catalogs/taxes'),
                    ]
                ),
                $this->permission(
                    'MANAGE_CURRENCIES',
                    'Manage currencies',
                    'Administrar monedas',
                    'Create, view, update and delete currencies.',
                    'Crear, consultar, editar y eliminar monedas.',
                    2,
                    [
                        $this->route('GET', 'currencies'),
                        $this->route('GET', 'currency/{currency}'),
                        $this->route('POST', 'currency'),
                        $this->route('PUT', 'currency/{currency}'),
                        $this->route('DELETE', 'currency/{currency}'),
                    ]
                ),
                $this->permission(
                    'MANAGE_COUNTRIES',
                    'Manage countries',
                    'Administrar países',
                    'Create, view, update and delete countries.',
                    'Crear, consultar, editar y eliminar países.',
                    3,
                    [
                        $this->route('GET', 'countries'),
                        $this->route('GET', 'country/{country}'),
                        $this->route('POST', 'country'),
                        $this->route('PUT', 'country/{country}'),
                        $this->route('DELETE', 'country/{country}'),
                        $this->route('GET', 'catalogs/currencies'),
                    ]
                ),
                $this->permission(
                    'MANAGE_STATES',
                    'Manage states',
                    'Administrar estados',
                    'Create, view, update and delete states.',
                    'Crear, consultar, editar y eliminar estados.',
                    4,
                    [
                        $this->route('GET', 'states'),
                        $this->route('GET', 'state/{state}'),
                        $this->route('POST', 'state'),
                        $this->route('PUT', 'state/{state}'),
                        $this->route('DELETE', 'state/{state}'),
                        $this->route('GET', 'catalogs/countries'),
                    ]
                ),
                $this->permission(
                    'MANAGE_TAXES',
                    'Manage taxes',
                    'Administrar impuestos',
                    'Create, view, update and delete taxes.',
                    'Crear, consultar, editar y eliminar impuestos.',
                    5,
                    [
                        $this->route('GET', 'taxes'),
                        $this->route('GET', 'tax/{tax}'),
                        $this->route('POST', 'tax'),
                        $this->route('PUT', 'tax/{tax}'),
                        $this->route('DELETE', 'tax/{tax}'),
                        $this->route('GET', 'catalogs/countries'),
                    ]
                ),
                $this->permission(
                    'MANAGE_CONTACT_BUSINESSES',
                    'Manage contact business types',
                    'Administrar tipos de negocio de contacto',
                    'Create, view, update and delete contact business types.',
                    'Crear, consultar, editar y eliminar tipos de negocio de contacto.',
                    6,
                    [
                        $this->route('GET', 'contact-businesses'),
                        $this->route('GET', 'contact-business/{contactBusiness}'),
                        $this->route('POST', 'contact-business'),
                        $this->route('PUT', 'contact-business/{contactBusiness}'),
                        $this->route('DELETE', 'contact-business/{contactBusiness}'),
                        $this->route('GET', 'catalogs/countries'),
                    ]
                ),
                $this->permission(
                    'MANAGE_LOST_REASONS',
                    'Manage lost reasons',
                    'Administrar motivos de pérdida',
                    'Create, view, update and delete lost reasons.',
                    'Crear, consultar, editar y eliminar motivos de pérdida.',
                    7,
                    [
                        $this->route('GET', 'lost-reasons'),
                        $this->route('GET', 'lost-reason/{lostReason}'),
                        $this->route('POST', 'lost-reason'),
                        $this->route('PUT', 'lost-reason/{lostReason}'),
                        $this->route('DELETE', 'lost-reason/{lostReason}'),
                    ]
                ),
                $this->permission(
                    'MANAGE_COMPANIES',
                    'Manage companies',
                    'Administrar empresas',
                    'Create, view, update and delete companies, including the image.',
                    'Crear, consultar, editar y eliminar empresas, incluida la imagen.',
                    8,
                    [
                        $this->route('GET', 'companies'),
                        $this->route('GET', 'company/{company}'),
                        $this->route('POST', 'company'),
                        $this->route('PUT', 'company/{company}'),
                        $this->route('DELETE', 'company/{company}'),
                        $this->route('POST', 'company/{company}/image'),
                        $this->route('DELETE', 'company/{company}/image'),
                        $this->route('GET', 'catalogs/countries'),
                        $this->route('GET', 'catalogs/states'),
                        $this->route('GET', 'catalogs/contact-businesses'),
                    ]
                ),
                $this->permission(
                    'MANAGE_CONTACT_ORIGINS',
                    'Manage contact origins',
                    'Administrar orígenes de contacto',
                    'Create, view, update and delete contact origins.',
                    'Crear, consultar, editar y eliminar orígenes de contacto.',
                    9,
                    [
                        $this->route('GET', 'contact-origins'),
                        $this->route('GET', 'contact-origin/{contactOrigin}'),
                        $this->route('POST', 'contact-origin'),
                        $this->route('PUT', 'contact-origin/{contactOrigin}'),
                        $this->route('DELETE', 'contact-origin/{contactOrigin}'),
                    ]
                ),

            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function contactsGroup(): array
    {
        return [
            'slug' => 'contacts',
            'name' => 'Contacts',
            'name_es' => 'Contactos',
            'sort_order' => 2,
            'permissions' => [
                $this->permission(
                    'GET_CONTACTS',
                    'View contacts',
                    'Ver contactos',
                    'View the contacts list.',
                    'Ver el listado de contactos.',
                    1,
                    [
                        $this->route('GET', 'contacts'),
                        $this->route('GET', 'statuses/{statusType}'),
                        $this->route('GET', 'tags'),
                        $this->route('GET', 'catalogs/countries'),
                        $this->route('GET', 'catalogs/states'),
                        $this->route('GET', 'catalogs/contact-businesses'),
                    ]
                ),
                $this->permission(
                    'GET_CUSTOMERS',
                    'View customers',
                    'Ver clientes',
                    'View the established customers list.',
                    'Ver el listado de clientes ya establecidos.',
                    2,
                    [
                        $this->route('GET', 'customers'),
                        // The customer detail lists contacts to link as related contacts.
                        $this->route('GET', 'contacts'),
                        // Status and business filters of the customers list.
                        $this->route('GET', 'statuses/{statusType}'),
                        $this->route('GET', 'catalogs/contact-businesses'),
                    ]
                ),
                $this->permission(
                    'GET_CONTACT_ID',
                    'View contact',
                    'Ver contacto',
                    'View a contact or customer.',
                    'Consultar un contacto o cliente.',
                    3,
                    [
                        $this->route('GET', 'contact/{contact}'),
                        $this->route('GET', 'statuses/{statusType}'),
                        $this->route('GET', 'tags'),
                        $this->route('GET', 'catalogs/countries'),
                        $this->route('GET', 'catalogs/states'),
                        $this->route('GET', 'catalogs/contact-businesses'),
                        ...$this->emailReadRoutes(),
                    ]
                ),
                $this->permission(
                    'POST_CONTACT',
                    'Create contact',
                    'Crear contacto',
                    'Create a contact or customer.',
                    'Crear un contacto o cliente.',
                    4,
                    [
                        $this->route('POST', 'contact'),
                        $this->route('GET', 'statuses/{statusType}'),
                        $this->route('GET', 'catalogs/countries'),
                        $this->route('GET', 'catalogs/states'),
                        $this->route('GET', 'catalogs/contact-businesses'),
                        $this->route('GET', 'catalogs/contact-origins'),
                    ]
                ),
                $this->permission(
                    'PUT_CONTACT_ID',
                    'Update contact',
                    'Editar contacto',
                    'Update a contact or customer, including the profile image.',
                    'Editar un contacto o cliente, incluida la imagen de perfil.',
                    5,
                    [
                        $this->route('PUT', 'contact/{contact}'),
                        $this->route('POST', 'contact/{contact}/image'),
                        $this->route('DELETE', 'contact/{contact}/image'),
                        $this->route('POST', 'contact/{contact}/status'),
                        $this->route('GET', 'statuses/{statusType}'),
                        $this->route('GET', 'catalogs/countries'),
                        $this->route('GET', 'catalogs/states'),
                        $this->route('GET', 'catalogs/contact-businesses'),
                        $this->route('GET', 'catalogs/contact-origins'),
                    ]
                ),
                $this->permission(
                    'DELETE_CONTACT_ID',
                    'Delete contact',
                    'Eliminar contacto',
                    'Delete a contact or customer.',
                    'Eliminar un contacto o cliente.',
                    6,
                    [$this->route('DELETE', 'contact/{contact}')]
                ),
            ],
            'children' => [$this->contactLogsGroup(), $this->contactAiGroup()],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function contactLogsGroup(): array
    {
        return [
            'slug' => 'contacts.logs',
            'name' => 'Logs',
            'name_es' => 'Bitácora',
            'sort_order' => 1,
            'permissions' => [
                $this->permission(
                    'GET_CONTACT_ID_LOGS',
                    'View contact logs',
                    'Ver bitácora de contactos',
                    'View contact logs, log detail and reactions.',
                    'Ver bitácora de contactos, detalle y reacciones.',
                    1,
                    [
                        $this->route('GET', 'contact/{contact}/logs'),
                        $this->route('GET', 'contact/{contact}/log/{log}'),
                        $this->route('GET', 'contact/{contact}/log/{log}/reactions'),
                    ]
                ),
                $this->permission(
                    'POST_CONTACT_ID_LOG',
                    'Write contact logs',
                    'Escribir bitácora de contactos',
                    'Create or update contact logs, attachments and reactions.',
                    'Crear o editar bitácora de contactos, adjuntos y reacciones.',
                    2,
                    [
                        $this->route('POST', 'contact/{contact}/log'),
                        $this->route('PUT', 'contact/{contact}/log/{log}'),
                        $this->route('POST', 'contact/{contact}/log/{log}/attachment'),
                        $this->route('DELETE', 'contact/{contact}/log/{log}/attachment/{attachment}'),
                        $this->route('POST', 'contact/{contact}/log/{log}/reaction'),
                        $this->route('DELETE', 'contact/{contact}/log/{log}/reaction'),
                    ]
                ),
                $this->permission(
                    'DELETE_CONTACT_ID_LOG_ID',
                    'Delete contact log',
                    'Eliminar bitácora de contactos',
                    'Delete a contact log.',
                    'Eliminar una entrada de bitácora de contactos.',
                    3,
                    [$this->route('DELETE', 'contact/{contact}/log/{log}')]
                ),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function contactAiGroup(): array
    {
        return [
            'slug' => 'contacts.ai',
            'name' => 'AI insights',
            'name_es' => 'Análisis con IA',
            'sort_order' => 2,
            'permissions' => [
                $this->permission(
                    'GET_CONTACT_ID_AI',
                    'View AI insights',
                    'Ver análisis con IA',
                    'View the latest AI summary and suggested opportunities and events of a contact.',
                    'Ver el último resumen y las oportunidades y eventos sugeridos por IA de un contacto.',
                    1,
                    [$this->route('GET', 'contact/{contact}/ai/{type}')]
                ),
                $this->permission(
                    'POST_CONTACT_ID_AI',
                    'Generate AI insights',
                    'Generar análisis con IA',
                    'Generate an AI summary and suggested opportunities and events from the contact history.',
                    'Generar con IA un resumen y oportunidades y eventos sugeridos a partir del historial del contacto.',
                    2,
                    [$this->route('POST', 'contact/{contact}/ai/{type}')]
                ),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function opportunitiesGroup(): array
    {
        return [
            'slug' => 'opportunities',
            'name' => 'Opportunities',
            'name_es' => 'Oportunidades',
            'sort_order' => 3,
            'permissions' => [
                $this->permission(
                    'GET_OPPORTUNITIES',
                    'View opportunities',
                    'Ver oportunidades',
                    'View the opportunities list and opportunity detail.',
                    'Ver el listado y el detalle de oportunidades.',
                    1,
                    [
                        $this->route('GET', 'opportunities'),
                        $this->route('GET', 'opportunity/{opportunity}'),
                        $this->route('GET', 'sale/{sale}'),
                        $this->route('GET', 'statuses/{statusType}'),
                        $this->route('GET', 'tags'),
                        $this->route('GET', 'catalogs/currencies'),
                        $this->route('GET', 'catalogs/lost-reasons'),
                        ...$this->emailReadRoutes(),
                    ]
                ),
                $this->permission(
                    'POST_OPPORTUNITY',
                    'Create opportunity',
                    'Crear oportunidad',
                    'Create an opportunity.',
                    'Crear una oportunidad.',
                    2,
                    [
                        $this->route('POST', 'opportunity'),
                        $this->route('GET', 'catalogs/currencies'),
                        $this->route('GET', 'catalogs/lost-reasons'),
                    ]
                ),
                $this->permission(
                    'PUT_OPPORTUNITY_ID',
                    'Update opportunity',
                    'Editar oportunidad',
                    'Update an opportunity or its status.',
                    'Editar una oportunidad o su estatus.',
                    3,
                    [
                        $this->route('PUT', 'opportunity/{opportunity}'),
                        $this->route('POST', 'opportunity/{opportunity}/status'),
                        $this->route('GET', 'catalogs/currencies'),
                        $this->route('GET', 'catalogs/lost-reasons'),
                    ]
                ),
                $this->permission(
                    'DELETE_OPPORTUNITY_ID',
                    'Delete opportunity',
                    'Eliminar oportunidad',
                    'Delete an opportunity.',
                    'Eliminar una oportunidad.',
                    4,
                    [$this->route('DELETE', 'opportunity/{opportunity}')]
                ),
            ],
            'children' => [$this->opportunityLogsGroup()],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function opportunityLogsGroup(): array
    {
        return [
            'slug' => 'opportunities.logs',
            'name' => 'Logs',
            'name_es' => 'Bitácora',
            'sort_order' => 1,
            'permissions' => [
                $this->permission(
                    'GET_SALE_ID_LOGS',
                    'View sale logs',
                    'Ver bitácora de ventas',
                    'View sale logs, log detail and reactions.',
                    'Ver bitácora de ventas, detalle y reacciones.',
                    1,
                    [
                        $this->route('GET', 'sale/{sale}/logs'),
                        $this->route('GET', 'sale/{sale}/log/{log}'),
                        $this->route('GET', 'sale/{sale}/log/{log}/reactions'),
                    ]
                ),
                $this->permission(
                    'POST_SALE_ID_LOG',
                    'Write sale logs',
                    'Escribir bitácora de ventas',
                    'Create or update sale logs, attachments and reactions.',
                    'Crear o editar bitácora de ventas, adjuntos y reacciones.',
                    2,
                    [
                        $this->route('POST', 'sale/{sale}/log'),
                        $this->route('PUT', 'sale/{sale}/log/{log}'),
                        $this->route('POST', 'sale/{sale}/log/{log}/attachment'),
                        $this->route('DELETE', 'sale/{sale}/log/{log}/attachment/{attachment}'),
                        $this->route('POST', 'sale/{sale}/log/{log}/reaction'),
                        $this->route('DELETE', 'sale/{sale}/log/{log}/reaction'),
                    ]
                ),
                $this->permission(
                    'DELETE_SALE_ID_LOG_ID',
                    'Delete sale log',
                    'Eliminar bitácora de ventas',
                    'Delete a sale log.',
                    'Eliminar una entrada de bitácora de ventas.',
                    3,
                    [$this->route('DELETE', 'sale/{sale}/log/{log}')]
                ),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function quotesGroup(): array
    {
        return [
            'slug' => 'quotes',
            'name' => 'Quotes',
            'name_es' => 'Cotizaciones',
            'sort_order' => 4,
            'permissions' => [
                $this->permission(
                    'GET_QUOTES',
                    'View quotes',
                    'Ver cotizaciones',
                    'View the quotes list and quote detail.',
                    'Ver el listado y el detalle de cotizaciones.',
                    1,
                    [
                        $this->route('GET', 'quotes'),
                        $this->route('GET', 'quote/{quote}'),
                        $this->route('GET', 'quote/{quote}/pdf'),
                        $this->route('GET', 'sale/{sale}'),
                        $this->route('GET', 'statuses/{statusType}'),
                        $this->route('GET', 'catalogs/currencies'),
                        $this->route('GET', 'catalogs/products'),
                        $this->route('GET', 'catalogs/taxes'),
                        ...$this->emailReadRoutes(),
                    ]
                ),
                $this->permission(
                    'POST_QUOTE',
                    'Create quote',
                    'Crear cotización',
                    'Create a quote.',
                    'Crear una cotización.',
                    2,
                    [
                        $this->route('POST', 'quote'),
                        $this->route('GET', 'catalogs/currencies'),
                        $this->route('GET', 'catalogs/products'),
                        $this->route('GET', 'catalogs/taxes'),
                    ]
                ),
                $this->permission(
                    'PUT_QUOTE_ID',
                    'Update quote',
                    'Editar cotización',
                    'Update a quote.',
                    'Editar una cotización.',
                    3,
                    [
                        $this->route('PUT', 'quote/{quote}'),
                        $this->route('POST', 'quote/{quote}/status'),
                        $this->route('GET', 'catalogs/currencies'),
                        $this->route('GET', 'catalogs/products'),
                        $this->route('GET', 'catalogs/taxes'),
                    ]
                ),
                $this->permission(
                    'DELETE_QUOTE_ID',
                    'Delete quote',
                    'Eliminar cotización',
                    'Delete a quote.',
                    'Eliminar una cotización.',
                    4,
                    [$this->route('DELETE', 'quote/{quote}')]
                ),
                $this->permission(
                    'QUOTE_APPLY_DISCOUNT',
                    'Apply discounts',
                    'Aplicar descuentos',
                    'Apply a line discount when saving a quote.',
                    'Aplicar un descuento por partida al guardar una cotización.',
                    5,
                    []
                ),
                $this->permission(
                    'QUOTE_EDIT_PRICE',
                    'Edit product price',
                    'Modificar el precio del producto',
                    'Change a product unit price when saving a quote.',
                    'Modificar el precio unitario de un producto al guardar una cotización.',
                    6,
                    []
                ),
                $this->permission(
                    'POST_QUOTE_ID_CLONE',
                    'Clone quote',
                    'Clonar cotización',
                    'Create an exact copy of a quote linked to the original.',
                    'Crear una copia exacta de una cotización ligada al original.',
                    7,
                    [$this->route('POST', 'quote/{quote}/clone')]
                ),
                $this->permission(
                    'POST_QUOTE_ID_EMAIL',
                    'Draft a quote email with AI',
                    'Redactar correo de cotización con IA',
                    'Draft a quote email with AI.',
                    'Redactar un correo de cotización con IA.',
                    8,
                    [
                        $this->route('POST', 'quote/{quote}/email/draft'),
                    ]
                ),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function invoicesGroup(): array
    {
        return [
            'slug' => 'invoices',
            'name' => 'Invoices',
            'name_es' => 'Facturas',
            'sort_order' => 5,
            'permissions' => [
                $this->permission(
                    'GET_INVOICES',
                    'View invoices',
                    'Ver facturas',
                    'View the invoices list and invoice detail.',
                    'Ver el listado y el detalle de facturas.',
                    1,
                    [
                        $this->route('GET', 'invoices'),
                        $this->route('GET', 'invoice/{invoice}'),
                        $this->route('GET', 'invoice/{invoice}/pdf'),
                        $this->route('GET', 'sale/{sale}'),
                        $this->route('GET', 'statuses/{statusType}'),
                        $this->route('GET', 'catalogs/currencies'),
                        $this->route('GET', 'catalogs/products'),
                        $this->route('GET', 'catalogs/taxes'),
                        ...$this->emailReadRoutes(),
                    ]
                ),
                $this->permission(
                    'POST_INVOICE',
                    'Create invoice',
                    'Crear factura',
                    'Create an invoice.',
                    'Crear una factura.',
                    2,
                    [
                        $this->route('POST', 'invoice'),
                        $this->route('GET', 'catalogs/currencies'),
                        $this->route('GET', 'catalogs/products'),
                        $this->route('GET', 'catalogs/taxes'),
                    ]
                ),
                $this->permission(
                    'PUT_INVOICE_ID',
                    'Update invoice',
                    'Editar factura',
                    'Update an invoice.',
                    'Editar una factura.',
                    3,
                    [
                        $this->route('PUT', 'invoice/{invoice}'),
                        $this->route('POST', 'invoice/{invoice}/status'),
                        $this->route('POST', 'invoice/{invoice}/attachment'),
                        $this->route('DELETE', 'invoice/{invoice}/attachment/{attachment}'),
                        $this->route('GET', 'catalogs/currencies'),
                        $this->route('GET', 'catalogs/products'),
                        $this->route('GET', 'catalogs/taxes'),
                    ]
                ),
                $this->permission(
                    'DELETE_INVOICE_ID',
                    'Delete invoice',
                    'Eliminar factura',
                    'Delete an invoice.',
                    'Eliminar una factura.',
                    4,
                    [$this->route('DELETE', 'invoice/{invoice}')]
                ),
                $this->permission(
                    'POST_INVOICE_ID_EMAIL',
                    'Draft an invoice email with AI',
                    'Redactar correo de factura con IA',
                    'Draft an invoice email with AI.',
                    'Redactar un correo de factura con IA.',
                    5,
                    [
                        $this->route('POST', 'invoice/{invoice}/email/draft'),
                    ]
                ),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function paymentsGroup(): array
    {
        return [
            'slug' => 'payments',
            'name' => 'Payments',
            'name_es' => 'Pagos',
            'sort_order' => 6,
            'permissions' => [
                $this->permission(
                    'GET_PAYMENTS',
                    'View payments',
                    'Ver pagos',
                    'View the payments list and payment detail.',
                    'Ver el listado y el detalle de pagos.',
                    1,
                    [
                        $this->route('GET', 'payments'),
                        $this->route('GET', 'payment/{payment}'),
                        $this->route('GET', 'payment-methods'),
                        $this->route('GET', 'statuses/{statusType}'),
                        $this->route('GET', 'catalogs/currencies'),
                        ...$this->emailReadRoutes(),
                    ]
                ),
                $this->permission(
                    'POST_PAYMENT',
                    'Create payment',
                    'Crear pago',
                    'Register a payment.',
                    'Registrar un pago.',
                    2,
                    [
                        $this->route('POST', 'payment'),
                        $this->route('GET', 'payment-methods'),
                        $this->route('GET', 'statuses/{statusType}'),
                        $this->route('GET', 'catalogs/currencies'),
                    ]
                ),
                $this->permission(
                    'PUT_PAYMENT_ID',
                    'Update payment',
                    'Editar pago',
                    'Update a payment.',
                    'Editar un pago.',
                    3,
                    [
                        $this->route('PUT', 'payment/{payment}'),
                        $this->route('POST', 'payment/{payment}/status'),
                        $this->route('GET', 'catalogs/currencies'),
                    ]
                ),
                $this->permission(
                    'DELETE_PAYMENT_ID',
                    'Delete payment',
                    'Eliminar pago',
                    'Delete a payment.',
                    'Eliminar un pago.',
                    4,
                    [$this->route('DELETE', 'payment/{payment}')]
                ),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function eventsGroup(): array
    {
        return [
            'slug' => 'events',
            'name' => 'Events',
            'name_es' => 'Eventos',
            'sort_order' => 7,
            'permissions' => [
                $this->permission(
                    'GET_EVENTS',
                    'View events',
                    'Ver eventos',
                    'View the events list and event detail.',
                    'Ver el listado y el detalle de eventos.',
                    1,
                    [
                        $this->route('GET', 'events'),
                        $this->route('GET', 'event/{event}'),
                        $this->route('GET', 'event/{event}/time-logs'),
                        $this->route('GET', 'event-timer/active'),
                        $this->route('GET', 'event-types'),
                        $this->route('GET', 'statuses/{statusType}'),
                        ...$this->emailReadRoutes(),
                    ]
                ),
                $this->permission(
                    'POST_EVENT',
                    'Create event',
                    'Crear evento',
                    'Create an event and assign its contacts.',
                    'Crear un evento y asignar sus contactos.',
                    2,
                    [
                        $this->route('POST', 'event'),
                        $this->route('GET', 'event-types'),
                        $this->route('GET', 'statuses/{statusType}'),
                    ]
                ),
                $this->permission(
                    'PUT_EVENT_ID',
                    'Update event',
                    'Editar evento',
                    'Update an event, its contact or its status.',
                    'Editar un evento, su contacto o su estatus.',
                    3,
                    [
                        $this->route('PUT', 'event/{event}'),
                        $this->route('POST', 'event/{event}/status'),
                        $this->route('POST', 'event/{event}/timer/start'),
                        $this->route('POST', 'event/{event}/timer/pause'),
                        $this->route('POST', 'event/{event}/timer/sync'),
                        $this->route('GET', 'event-types'),
                        $this->route('GET', 'statuses/{statusType}'),
                    ]
                ),
                $this->permission(
                    'DELETE_EVENT_ID',
                    'Delete event',
                    'Eliminar evento',
                    'Delete an event.',
                    'Eliminar un evento.',
                    4,
                    [$this->route('DELETE', 'event/{event}')]
                ),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function usersGroup(): array
    {
        return [
            'slug' => 'users',
            'name' => 'Users',
            'name_es' => 'Usuarios',
            'sort_order' => 8,
            'permissions' => [
                $this->permission(
                    'GET_USERS',
                    'View users',
                    'Ver usuarios',
                    'View the users list and logins lookup.',
                    'Ver el listado de usuarios y la búsqueda de logins.',
                    1,
                    [
                        $this->route('GET', 'users'),
                        $this->route('GET', 'users/logins'),
                        $this->route('GET', 'catalogs/countries'),
                        $this->route('GET', 'catalogs/states'),
                        $this->route('GET', 'catalogs/companies'),
                    ]
                ),
                $this->permission(
                    'GET_USER_ID',
                    'View user',
                    'Ver usuario',
                    'View a user.',
                    'Consultar un usuario.',
                    2,
                    [
                        $this->route('GET', 'user/{user}'),
                        $this->route('GET', 'catalogs/countries'),
                        $this->route('GET', 'catalogs/states'),
                        $this->route('GET', 'catalogs/companies'),
                    ]
                ),
                $this->permission(
                    'POST_USER',
                    'Create user',
                    'Crear usuario',
                    'Create a user.',
                    'Crear un usuario.',
                    3,
                    [
                        $this->route('POST', 'user'),
                        $this->route('GET', 'catalogs/countries'),
                        $this->route('GET', 'catalogs/states'),
                        $this->route('GET', 'catalogs/companies'),
                    ]
                ),
                $this->permission(
                    'PUT_USER_ID',
                    'Update user',
                    'Editar usuario',
                    'Update a user, including the profile image.',
                    'Editar un usuario, incluida la imagen de perfil.',
                    4,
                    [
                        $this->route('PUT', 'user/{user}'),
                        $this->route('GET', 'user/{user}/email-signature/default'),
                        $this->route('POST', 'user/{user}/image'),
                        $this->route('DELETE', 'user/{user}/image'),
                        $this->route('GET', 'catalogs/countries'),
                        $this->route('GET', 'catalogs/states'),
                        $this->route('GET', 'catalogs/companies'),
                    ]
                ),
                $this->permission(
                    'DELETE_USER_ID',
                    'Delete user',
                    'Eliminar usuario',
                    'Delete a user.',
                    'Eliminar un usuario.',
                    5,
                    [$this->route('DELETE', 'user/{user}')]
                ),
                $this->permission(
                    'PUT_USER_ID_PASSWORD',
                    'Change user password',
                    'Cambiar contraseña de usuario',
                    'Change another user password. Own password does not require this permission.',
                    'Cambiar la contraseña de otro usuario. La propia no requiere este permiso.',
                    6,
                    [$this->route('PUT', 'user/{user}/password', skipIfSelf: true)]
                ),
                $this->permission(
                    'POST_USER_ID_CONFIG',
                    'Change user config',
                    'Cambiar configuración de usuario',
                    'Change another user preferences. Own preferences do not require this permission.',
                    'Cambiar las preferencias de otro usuario. Las propias no requieren este permiso.',
                    7,
                    [
                        $this->route('POST', 'user/{user}/config', skipIfSelf: true),
                        $this->route('GET', 'user/{user}/email-signature/default', skipIfSelf: true),
                    ]
                ),
            ],
            'children' => [$this->userLogsGroup()],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function userLogsGroup(): array
    {
        return [
            'slug' => 'users.logs',
            'name' => 'Logs',
            'name_es' => 'Bitácora',
            'sort_order' => 1,
            'permissions' => [
                $this->permission(
                    'GET_USER_ID_LOGS',
                    'View user logs',
                    'Ver bitácora de usuarios',
                    'View user logs, log detail and reactions.',
                    'Ver bitácora de usuarios, detalle y reacciones.',
                    1,
                    [
                        $this->route('GET', 'user/{user}/logs'),
                        $this->route('GET', 'user/{user}/log/{log}'),
                        $this->route('GET', 'user/{user}/log/{log}/reactions'),
                    ]
                ),
                $this->permission(
                    'POST_USER_ID_LOG',
                    'Write user logs',
                    'Escribir bitácora de usuarios',
                    'Create or update user logs, attachments and reactions.',
                    'Crear o editar bitácora de usuarios, adjuntos y reacciones.',
                    2,
                    [
                        $this->route('POST', 'user/{user}/log'),
                        $this->route('PUT', 'user/{user}/log/{log}'),
                        $this->route('POST', 'user/{user}/log/{log}/attachment'),
                        $this->route('DELETE', 'user/{user}/log/{log}/attachment/{attachment}'),
                        $this->route('POST', 'user/{user}/log/{log}/reaction'),
                        $this->route('DELETE', 'user/{user}/log/{log}/reaction'),
                    ]
                ),
                $this->permission(
                    'DELETE_USER_ID_LOG_ID',
                    'Delete user log',
                    'Eliminar bitácora de usuarios',
                    'Delete a user log.',
                    'Eliminar una entrada de bitácora de usuarios.',
                    3,
                    [$this->route('DELETE', 'user/{user}/log/{log}')]
                ),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function administrationGroup(): array
    {
        return [
            'slug' => 'administration',
            'name' => 'Administration',
            'name_es' => 'Administración',
            'sort_order' => 9,
            'permissions' => [
                $this->permission(
                    'GET_PERMISSION_GROUPS',
                    'Manage permissions',
                    'Administrar permisos',
                    'View the permission catalog and assign extra permissions to a user.',
                    'Ver el catálogo de permisos y asignar permisos extra a un usuario.',
                    1,
                    [
                        $this->route('GET', 'permission-groups'),
                        $this->route('POST', 'user/{user}/permissions'),
                        $this->route('GET', 'permissions'),
                        $this->route('POST', 'permissions/assign'),
                        $this->route('GET', 'permission/{permission}'),
                        $this->route('POST', 'permission/{permission}/users'),
                        $this->route('DELETE', 'permission/{permission}/users/{user}'),
                        $this->route('POST', 'permission/{permission}/profiles'),
                        $this->route('DELETE', 'permission/{permission}/profiles/{profile}'),
                    ]
                ),
                $this->permission(
                    'GET_PROFILES',
                    'Manage profiles',
                    'Administrar perfiles',
                    'View, create, update and delete user profiles.',
                    'Consultar, crear, editar y eliminar perfiles de usuario.',
                    2,
                    [
                        $this->route('GET', 'profiles'),
                        $this->route('POST', 'profile'),
                        $this->route('GET', 'profile/{profile}'),
                        $this->route('PUT', 'profile/{profile}'),
                        $this->route('DELETE', 'profile/{profile}'),
                        $this->route('POST', 'profile/{profile}/users'),
                        $this->route('DELETE', 'profile/{profile}/users/{user}'),
                    ]
                ),
                $this->permission(
                    'GET_STATUSES',
                    'Manage statuses',
                    'Administrar estatus',
                    'View, create, update and delete statuses.',
                    'Consultar, crear, editar y eliminar estatus.',
                    3,
                    [
                        $this->route('GET', 'statuses'),
                        $this->route('POST', 'status'),
                        $this->route('GET', 'status/{status}'),
                        $this->route('PUT', 'status/{status}'),
                        $this->route('DELETE', 'status/{status}'),
                    ]
                ),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function salesGoalsGroup(): array
    {
        return [
            'slug' => 'sales_goals',
            'name' => 'Sales goals',
            'name_es' => 'Metas de venta',
            'sort_order' => 10,
            'permissions' => [
                $this->permission(
                    'GET_SALES_GOALS_COMPLIANCE',
                    'View my goal progress',
                    'Ver mi avance de metas',
                    'View your own progress towards your goal for the period.',
                    'Ver tu propio avance de la meta del periodo.',
                    1,
                    [
                        $this->route('GET', 'sales-goals/compliance'),
                    ]
                ),
                $this->permission(
                    'SALES_GOALS_SUMMARY',
                    'View goal summary',
                    'Ver resumen de metas',
                    'View the goal progress summary and the compliance of every seller.',
                    'Ver el resumen de avance de metas y el cumplimiento de cada vendedor.',
                    2,
                    [
                        $this->route('GET', 'sales-goals/summary'),
                        $this->route('GET', 'sales-goals/compliance'),
                        $this->route('GET', 'sales-goal-metrics'),
                    ]
                ),
                $this->permission(
                    'SALES_GOALS_MANAGE',
                    'Manage goals',
                    'Administrar metas',
                    'View, create, update and delete the monthly goals of each seller.',
                    'Consultar, crear, editar y eliminar las metas mensuales de cada vendedor.',
                    3,
                    [
                        $this->route('GET', 'sales-goals'),
                        $this->route('GET', 'sales-goal-metrics'),
                        $this->route('POST', 'sales-goal'),
                        $this->route('GET', 'sales-goal/{salesGoal}'),
                        $this->route('PUT', 'sales-goal/{salesGoal}'),
                        $this->route('DELETE', 'sales-goal/{salesGoal}'),
                    ]
                ),
                $this->permission(
                    'SALES_GOALS_CLOSE',
                    'Close goal periods',
                    'Cerrar periodos de metas',
                    'Close a period to generate the statements of every seller and apply their records.',
                    'Cerrar un periodo para generar los estados de cuenta de todos los vendedores y aplicar sus registros.',
                    4,
                    [
                        $this->route('POST', 'sales-goal/close'),
                    ]
                ),
                $this->permission(
                    'GET_SALES_GOAL_PAYMENTS',
                    'View goal closings',
                    'Ver cierres de metas',
                    'View the list of closed periods.',
                    'Ver el listado de periodos cerrados.',
                    5,
                    [
                        $this->route('GET', 'sales-goal-payments'),
                    ]
                ),
                $this->permission(
                    'GET_SALES_GOAL_PAYMENT_ID',
                    'View goal closing detail',
                    'Consultar cierre de metas',
                    'View a closed period with the statement of every seller.',
                    'Consultar un periodo cerrado con el estado de cuenta de cada vendedor.',
                    6,
                    [
                        $this->route('GET', 'sales-goal-payment/{salesGoalPayment}'),
                    ]
                ),
                $this->permission(
                    'DELETE_SALES_GOAL_PAYMENT_ID',
                    'Delete goal closings',
                    'Eliminar cierres de metas',
                    'Delete the latest closed period and release its records for the next closing.',
                    'Eliminar el último periodo cerrado y liberar sus registros para el siguiente cierre.',
                    7,
                    [
                        $this->route('DELETE', 'sales-goal-payment/{salesGoalPayment}'),
                    ]
                ),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function dashboardGroup(): array
    {
        return [
            'slug' => 'dashboard',
            'name' => 'Dashboard',
            'name_es' => 'Dashboard',
            'sort_order' => 11,
            'permissions' => [
                $this->permission(
                    'DASHBOARD_VIEW',
                    'View dashboard',
                    'Ver dashboard',
                    'View the counts, amounts and charts of a period. Only admins see the whole team and the sellers widget.',
                    'Ver los conteos, montos y gráficas de un periodo. Solo los administradores ven a todo el equipo y el widget de vendedores.',
                    1,
                    [
                        $this->route('GET', 'dashboard/summary'),
                        $this->route('GET', 'dashboard/opportunities-by-status'),
                        $this->route('GET', 'dashboard/invoices-by-status'),
                        $this->route('GET', 'dashboard/top-customers'),
                        $this->route('GET', 'dashboard/sellers'),
                        $this->route('GET', 'dashboard/receivables'),
                        $this->route('GET', 'dashboard/alerts'),
                        $this->route('GET', 'dashboard/win-rate'),
                    ]
                ),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function assistantGroup(): array
    {
        return [
            'slug' => 'assistant',
            'name' => 'AI assistant',
            'name_es' => 'Asistente IA',
            'sort_order' => 12,
            'permissions' => [
                $this->permission(
                    'GET_ASSISTANT_CONVERSATIONS',
                    'View conversations',
                    'Ver conversaciones',
                    'View your conversations with the AI assistant and their answers.',
                    'Ver tus conversaciones con el asistente de IA y sus respuestas.',
                    1,
                    [
                        $this->route('GET', 'assistant/conversations'),
                        $this->route('GET', 'assistant/conversation/{conversation}'),
                    ]
                ),
                $this->permission(
                    'POST_ASSISTANT_CONVERSATION',
                    'Ask the assistant',
                    'Preguntar al asistente',
                    'Ask about the notes, events and documents you can see. Sales metrics also require the dashboard permission.',
                    'Preguntar sobre las notas, eventos y documentos que puedes ver. Las métricas de ventas requieren además el permiso del dashboard.',
                    2,
                    [
                        $this->route('POST', 'assistant/conversation'),
                        $this->route('POST', 'assistant/conversation/{conversation}/message'),
                    ]
                ),
                $this->permission(
                    'DELETE_ASSISTANT_CONVERSATION_ID',
                    'Delete conversations',
                    'Eliminar conversaciones',
                    'Delete your conversations with the AI assistant.',
                    'Eliminar tus conversaciones con el asistente de IA.',
                    3,
                    [$this->route('DELETE', 'assistant/conversation/{conversation}')]
                ),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function emailsGroup(): array
    {
        return [
            'slug' => 'emails',
            'name' => 'Emails',
            'name_es' => 'Correos',
            'sort_order' => 13,
            'permissions' => [
                $this->permission(
                    'GET_EMAILS',
                    'View emails',
                    'Ver correos',
                    'View the emails list, email detail and attachments.',
                    'Ver el listado, el detalle y los adjuntos de correos.',
                    1,
                    [
                        $this->route('GET', 'emails'),
                        ...$this->emailReadRoutes(),
                    ]
                ),
                $this->permission(
                    'POST_EMAIL',
                    'Send email',
                    'Enviar correo',
                    'Send an email, draft one, look up users for BCC and follow the delivery of sent emails.',
                    'Enviar un correo, redactar un borrador, consultar usuarios para BCC y seguir la entrega de los correos enviados.',
                    2,
                    [
                        $this->route('POST', 'email'),
                        $this->route('POST', 'email/draft'),
                        $this->route('GET', 'catalogs/users'),
                        $this->route('GET', 'catalogs/emails'),
                    ]
                ),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function reportsGroup(): array
    {
        return [
            'slug' => 'reports',
            'name' => 'Reports',
            'name_es' => 'Reportes',
            'sort_order' => 14,
            'permissions' => [
                $this->permission(
                    'GET_REPORT_OPPORTUNITY_FOLLOW_UP',
                    'Opportunity follow-up report',
                    'Reporte de seguimiento de oportunidades',
                    'View the opportunities with activity in a period, with their amount, payments, invoice, quotes and events.',
                    'Consultar las oportunidades con actividad en un periodo, con su monto, pagos, factura, cotizaciones y eventos.',
                    1,
                    [
                        $this->route('GET', 'reports/opportunity-follow-up'),
                        $this->route('GET', 'reports/opportunity-follow-up/summary'),
                        $this->route('GET', 'reports/opportunity-follow-up/{opportunity}'),
                        $this->route('GET', 'statuses/{statusType}'),
                        $this->route('GET', 'catalogs/currencies'),
                    ]
                ),
                $this->permission(
                    'GET_REPORT_SALES',
                    'Sales of the period report',
                    'Reporte de ventas del periodo',
                    'View the invoices and payments of a period, with what was sold and collected per seller.',
                    'Consultar las facturas y los pagos de un periodo, con lo vendido y lo cobrado por vendedor.',
                    2,
                    [
                        $this->route('GET', 'reports/sales/summary'),
                        $this->route('GET', 'reports/sales/invoices'),
                        $this->route('GET', 'reports/sales/invoices/{invoice}/payments'),
                        $this->route('GET', 'reports/sales/payments'),
                        $this->route('GET', 'statuses/{statusType}'),
                        $this->route('GET', 'catalogs/currencies'),
                        $this->route('GET', 'payment-methods'),
                    ]
                ),
                $this->permission(
                    'GET_REPORT_ACCOUNTS_RECEIVABLE',
                    'Accounts receivable report',
                    'Reporte de cuentas por cobrar',
                    'View the customers with unpaid invoices of a period, with what they owe and what is overdue.',
                    'Consultar los clientes con facturas sin pagar de un periodo, con lo que deben y lo vencido.',
                    3,
                    [
                        $this->route('GET', 'reports/accounts-receivable'),
                        $this->route('GET', 'reports/accounts-receivable/summary'),
                        $this->route('GET', 'reports/accounts-receivable/{contact}'),
                    ]
                ),
                $this->permission(
                    'GET_REPORT_SELLERS',
                    'Sellers report',
                    'Reporte de vendedores',
                    'View what each seller generated in a period: opportunities, events, quotes, invoices and payments, with what they sold and collected.',
                    'Consultar lo que generó cada vendedor en un periodo: oportunidades, eventos, cotizaciones, facturas y pagos, con lo vendido y lo cobrado.',
                    4,
                    [
                        $this->route('GET', 'reports/sellers'),
                        $this->route('GET', 'reports/sellers/summary'),
                        $this->route('GET', 'reports/sellers/{user}/{records}'),
                        $this->route('GET', 'users/logins'),
                        $this->route('GET', 'catalogs/companies'),
                    ]
                ),
            ],
        ];
    }

    /**
     * @param  list<array{method: string, uri: string, skip_if_self: bool}>  $routes
     * @return array<string, mixed>
     */
    private function permission(
        string $slug,
        string $name,
        string $nameEs,
        string $description,
        string $descriptionEs,
        int $sortOrder,
        array $routes
    ): array {
        return [
            'slug' => $slug,
            'name' => $name,
            'name_es' => $nameEs,
            'description' => $description,
            'description_es' => $descriptionEs,
            'sort_order' => $sortOrder,
            'routes' => $routes,
        ];
    }

    /**
     * Detail of a linked document can open the email and its attachments. Visibility still applies.
     *
     * @return list<array{method: string, uri: string, skip_if_self: bool}>
     */
    private function emailReadRoutes(): array
    {
        return [
            $this->route('GET', 'email/{email}'),
            $this->route('GET', 'email/{email}/attachment/{attachment}'),
        ];
    }

    /**
     * @return array{method: string, uri: string, skip_if_self: bool}
     */
    private function route(string $method, string $uri, bool $skipIfSelf = false): array
    {
        return [
            'method' => $method,
            'uri' => $uri,
            'skip_if_self' => $skipIfSelf,
        ];
    }
}
