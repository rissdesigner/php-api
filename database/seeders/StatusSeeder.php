<?php

namespace Database\Seeders;

use App\Models\Status;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class StatusSeeder extends Seeder
{
    public function run(): void
    {
        $table = (new Status)->getTable();
        $hasExtendedColumns = Schema::hasColumn($table, 'color');
        $allowedLifecycles = $hasExtendedColumns ? $this->allowedLifecycles($table) : null;

        foreach ($this->availableStatuses() as $status) {
            $attributes = [
                'name' => $status['name'],
                'name_spanish' => $status['name_spanish'],
                'order' => $status['order'],
                'priority' => $status['priority'],
            ];

            if ($hasExtendedColumns) {
                $attributes['color'] = $status['color'];
                $attributes['type'] = $status['type'];
                $attributes['status'] = $allowedLifecycles === null || in_array($status['status'], $allowedLifecycles, true)
                    ? $status['status']
                    : 'active';
            }

            Status::query()->updateOrCreate(['code' => $status['code']], $attributes);
        }

        if ($hasExtendedColumns) {
            $this->purgeLegacyContactStatuses();
        }
    }

    /**
     * @return list<array{code: string, name: string, name_spanish: string, order: int, priority: int, color: string, type: string, status: string}>
     */
    private function availableStatuses(): array
    {
        if (! $this->supportsExtendedStatusTypes()) {
            return array_values(array_filter(
                $this->statuses(),
                fn (array $status): bool => $status['type'] === 'contact'
            ));
        }

        $allowedTypes = $this->allowedTypes();

        if ($allowedTypes === null) {
            return $this->statuses();
        }

        return array_values(array_filter(
            $this->statuses(),
            fn (array $status): bool => in_array($status['type'], $allowedTypes, true)
        ));
    }

    /**
     * On MySQL the type column is an ENUM that later migrations widen, so earlier
     * migrations running this seeder must skip the types the column does not accept yet.
     *
     * @return list<string>|null
     */
    private function allowedTypes(): ?array
    {
        $column = collect(Schema::getColumns((new Status)->getTable()))->firstWhere('name', 'type');

        if (! preg_match('/^enum\((.*)\)$/i', (string) ($column['type'] ?? ''), $matches)) {
            return null;
        }

        return str_getcsv($matches[1], ',', "'");
    }

    /**
     * The lifecycle column only accepts 'draft' after add_draft_to_statuses_lifecycle, so earlier
     * migrations running this seeder store those statuses as 'active' until it widens the column.
     *
     * @return list<string>|null
     */
    private function allowedLifecycles(string $table): ?array
    {
        $definition = DB::getDriverName() === 'sqlite'
            ? (string) DB::table('sqlite_master')->where('type', 'table')->where('name', $table)->value('sql')
            : (string) (collect(Schema::getColumns($table))->firstWhere('name', 'status')['type'] ?? '');

        if (! preg_match('/(?:^enum|"status" varchar check \("status" in)\s*\(([^)]*)\)/i', $definition, $matches)) {
            return null;
        }

        preg_match_all("/'([^']*)'/", $matches[1], $values);

        return $values[1];
    }

    private function supportsExtendedStatusTypes(): bool
    {
        if (! Schema::hasColumn((new Status)->getTable(), 'type')) {
            return false;
        }

        foreach (Schema::getIndexes((new Status)->getTable()) as $index) {
            if (($index['unique'] ?? false) && ($index['columns'] ?? []) === ['type', 'color']) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<array{code: string, name: string, name_spanish: string, order: int, priority: int, color: string, type: string, status: string}>
     */
    private function statuses(): array
    {
        return [
            ['code' => 'CN_NEW', 'name' => 'New', 'name_spanish' => 'Nuevo', 'order' => 1, 'priority' => 10, 'color' => '#3B82F6', 'type' => 'contact', 'status' => 'draft'],
            ['code' => 'CN_CONTACTED', 'name' => 'Contacted', 'name_spanish' => 'Contactado', 'order' => 2, 'priority' => 20, 'color' => '#06B6D4', 'type' => 'contact', 'status' => 'active'],
            ['code' => 'CN_QUALIFIED', 'name' => 'Qualified', 'name_spanish' => 'Calificado', 'order' => 3, 'priority' => 30, 'color' => '#8B5CF6', 'type' => 'contact', 'status' => 'active'],
            ['code' => 'CN_INTERESTED', 'name' => 'Interested', 'name_spanish' => 'Interesado', 'order' => 4, 'priority' => 40, 'color' => '#A855F7', 'type' => 'contact', 'status' => 'active'],
            ['code' => 'CN_PROPOSAL', 'name' => 'Proposal / Quote', 'name_spanish' => 'Propuesta / Cotización', 'order' => 5, 'priority' => 50, 'color' => '#F59E0B', 'type' => 'contact', 'status' => 'active'],
            ['code' => 'CN_CLIENT', 'name' => 'Client', 'name_spanish' => 'Cliente', 'order' => 6, 'priority' => 80, 'color' => '#10B981', 'type' => 'contact', 'status' => 'completed'],
            ['code' => 'CN_NOT_INTERESTED', 'name' => 'Not interested', 'name_spanish' => 'No interesado', 'order' => 7, 'priority' => 15, 'color' => '#EF4444', 'type' => 'contact', 'status' => 'cancel'],
            ['code' => 'CN_NO_RESPONSE', 'name' => 'No response', 'name_spanish' => 'No responde', 'order' => 8, 'priority' => 25, 'color' => '#F87171', 'type' => 'contact', 'status' => 'cancel'],
            ['code' => 'CN_DISQUALIFIED', 'name' => 'Disqualified', 'name_spanish' => 'Descalificado', 'order' => 9, 'priority' => 35, 'color' => '#DC2626', 'type' => 'contact', 'status' => 'cancel'],
            ['code' => 'CN_LOST', 'name' => 'Lost', 'name_spanish' => 'Perdido', 'order' => 10, 'priority' => 5, 'color' => '#6B7280', 'type' => 'contact', 'status' => 'close'],
            ['code' => 'OPP_PROSPECTING', 'name' => 'Prospecting', 'name_spanish' => 'Prospección', 'order' => 1, 'priority' => 10, 'color' => '#3B82F6', 'type' => 'opportunity', 'status' => 'draft'],
            ['code' => 'OPP_INITIAL_CONTACT', 'name' => 'Initial contact', 'name_spanish' => 'Contacto inicial', 'order' => 2, 'priority' => 20, 'color' => '#06B6D4', 'type' => 'opportunity', 'status' => 'active'],
            ['code' => 'OPP_PROPOSAL', 'name' => 'Proposal', 'name_spanish' => 'Propuesta', 'order' => 3, 'priority' => 30, 'color' => '#8B5CF6', 'type' => 'opportunity', 'status' => 'active'],
            ['code' => 'OPP_NEGOTIATION', 'name' => 'Negotiation', 'name_spanish' => 'Negociación', 'order' => 4, 'priority' => 40, 'color' => '#A855F7', 'type' => 'opportunity', 'status' => 'active'],
            ['code' => 'OPP_QUOTE_SENT', 'name' => 'Quote sent', 'name_spanish' => 'Cotización enviada', 'order' => 5, 'priority' => 50, 'color' => '#F59E0B', 'type' => 'opportunity', 'status' => 'active'],
            ['code' => 'OPP_WON', 'name' => 'Won', 'name_spanish' => 'Ganada', 'order' => 6, 'priority' => 60, 'color' => '#22C55E', 'type' => 'opportunity', 'status' => 'completed'],
            ['code' => 'OPP_LOST', 'name' => 'Lost', 'name_spanish' => 'Perdida', 'order' => 7, 'priority' => 70, 'color' => '#EF4444', 'type' => 'opportunity', 'status' => 'cancel'],
            ['code' => 'QT_DRAFT', 'name' => 'Draft', 'name_spanish' => 'Borrador', 'order' => 1, 'priority' => 10, 'color' => '#3B82F6', 'type' => 'quote', 'status' => 'draft'],
            ['code' => 'QT_SENT', 'name' => 'Sent', 'name_spanish' => 'Enviada', 'order' => 2, 'priority' => 20, 'color' => '#06B6D4', 'type' => 'quote', 'status' => 'active'],
            ['code' => 'QT_ACCEPTED', 'name' => 'Accepted', 'name_spanish' => 'Aceptada', 'order' => 3, 'priority' => 30, 'color' => '#22C55E', 'type' => 'quote', 'status' => 'completed'],
            ['code' => 'QT_REJECTED', 'name' => 'Rejected', 'name_spanish' => 'Rechazada', 'order' => 4, 'priority' => 40, 'color' => '#EF4444', 'type' => 'quote', 'status' => 'cancel'],
            ['code' => 'QT_EXPIRED', 'name' => 'Expired', 'name_spanish' => 'Expirada', 'order' => 5, 'priority' => 50, 'color' => '#6B7280', 'type' => 'quote', 'status' => 'close'],
            ['code' => 'QT_CANCELLED', 'name' => 'Cancelled', 'name_spanish' => 'Cancelada', 'order' => 6, 'priority' => 60, 'color' => '#DC2626', 'type' => 'quote', 'status' => 'cancel'],
            ['code' => 'INV_DRAFT', 'name' => 'Draft', 'name_spanish' => 'Borrador', 'order' => 1, 'priority' => 10, 'color' => '#3B82F6', 'type' => 'invoice', 'status' => 'draft'],
            ['code' => 'INV_ISSUED', 'name' => 'Issued', 'name_spanish' => 'Emitida', 'order' => 2, 'priority' => 20, 'color' => '#06B6D4', 'type' => 'invoice', 'status' => 'active'],
            ['code' => 'INV_APPLIED', 'name' => 'Applied', 'name_spanish' => 'Aplicada', 'order' => 3, 'priority' => 30, 'color' => '#8B5CF6', 'type' => 'invoice', 'status' => 'active'],
            ['code' => 'INV_PAID', 'name' => 'Paid', 'name_spanish' => 'Pagada', 'order' => 4, 'priority' => 40, 'color' => '#22C55E', 'type' => 'invoice', 'status' => 'completed'],
            ['code' => 'INV_CANCELLED', 'name' => 'Cancelled', 'name_spanish' => 'Cancelada', 'order' => 5, 'priority' => 50, 'color' => '#EF4444', 'type' => 'invoice', 'status' => 'cancel'],
            ['code' => 'INV_OVERDUE', 'name' => 'Overdue', 'name_spanish' => 'Vencida', 'order' => 6, 'priority' => 60, 'color' => '#F97316', 'type' => 'invoice', 'status' => 'active'],
            ['code' => 'PAY_DRAFT', 'name' => 'Draft', 'name_spanish' => 'Borrador', 'order' => 1, 'priority' => 10, 'color' => '#3B82F6', 'type' => 'payment', 'status' => 'draft'],
            ['code' => 'PAY_APPLIED', 'name' => 'Applied', 'name_spanish' => 'Aplicado', 'order' => 2, 'priority' => 20, 'color' => '#22C55E', 'type' => 'payment', 'status' => 'completed'],
            ['code' => 'PAY_CANCEL', 'name' => 'Cancel', 'name_spanish' => 'Cancelado', 'order' => 3, 'priority' => 30, 'color' => '#EF4444', 'type' => 'payment', 'status' => 'cancel'],
            ['code' => 'EV_PENDING', 'name' => 'Pending', 'name_spanish' => 'Pendiente', 'order' => 1, 'priority' => 10, 'color' => '#3B82F6', 'type' => 'event', 'status' => 'draft'],
            ['code' => 'EV_RESCHEDULED', 'name' => 'Rescheduled', 'name_spanish' => 'Reagendado', 'order' => 2, 'priority' => 20, 'color' => '#F59E0B', 'type' => 'event', 'status' => 'active'],
            ['code' => 'EV_COMPLETED', 'name' => 'Completed', 'name_spanish' => 'Realizado', 'order' => 3, 'priority' => 30, 'color' => '#22C55E', 'type' => 'event', 'status' => 'completed'],
            ['code' => 'EV_CANCELLED', 'name' => 'Cancelled', 'name_spanish' => 'Cancelado', 'order' => 4, 'priority' => 40, 'color' => '#EF4444', 'type' => 'event', 'status' => 'cancel'],
        ];
    }

    private function purgeLegacyContactStatuses(): void
    {
        foreach ($this->legacyContactCodeMap() as $legacyCode => $currentCode) {
            $legacy = Status::query()->withTrashed()->where('code', $legacyCode)->first();

            if ($legacy === null) {
                continue;
            }

            $replacement = Status::query()->where('code', $currentCode)->first();

            if ($replacement !== null && Schema::hasTable('contacts')) {
                DB::table('contacts')
                    ->where('status_id', $legacy->id)
                    ->update(['status_id' => $replacement->id]);
            }

            $legacy->forceDelete();
        }

        $fallbackStatusId = Status::query()->where('code', 'CN_NEW')->value('id');

        foreach (['negotiation', 'won'] as $legacyCode) {
            $legacy = Status::query()->withTrashed()->where('code', $legacyCode)->first();

            if ($legacy === null) {
                continue;
            }

            if ($fallbackStatusId !== null && Schema::hasTable('contacts')) {
                DB::table('contacts')
                    ->where('status_id', $legacy->id)
                    ->update(['status_id' => $fallbackStatusId]);
            }

            $legacy->forceDelete();
        }
    }

    /**
     * @return array<string, string>
     */
    private function legacyContactCodeMap(): array
    {
        return [
            'new' => 'CN_NEW',
            'contacted' => 'CN_CONTACTED',
            'qualified' => 'CN_QUALIFIED',
            'interested' => 'CN_INTERESTED',
            'proposal' => 'CN_PROPOSAL',
            'client' => 'CN_CLIENT',
            'not_interested' => 'CN_NOT_INTERESTED',
            'no_response' => 'CN_NO_RESPONSE',
            'disqualified' => 'CN_DISQUALIFIED',
            'lost' => 'CN_LOST',
        ];
    }
}
