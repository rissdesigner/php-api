<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Demo documents are rebuilt with migrate:refresh and the seeders.
 * Quotes and invoices are not rewritten here.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('permissions')->where('slug', 'QUOTE_APPLY_DISCOUNT')->update([
            'description' => 'Apply a line discount when saving a quote.',
            'description_es' => 'Aplicar un descuento por partida al guardar una cotización.',
        ]);
    }

    public function down(): void
    {
        DB::table('permissions')->where('slug', 'QUOTE_APPLY_DISCOUNT')->update([
            'description' => 'Apply a header or line discount when saving a quote.',
            'description_es' => 'Aplicar un descuento de encabezado o de línea al guardar una cotización.',
        ]);
    }
};
