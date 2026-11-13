<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MySQL (InnoDB) indexed every foreign key column on its own; PostgreSQL does not. These are the foreign keys
 * that are not the leading column of an existing index.
 */
return new class extends Migration
{
    private const COLUMNS = [
        'addresses' => ['country_id', 'state_id', 'updated_by'],
        'ai_generations' => ['created_by', 'event_id'],
        'contact_address' => ['address_id'],
        'contact_log_reactions' => ['user_id'],
        'contact_logs' => ['created_by', 'updated_by'],
        'contact_phones' => ['country_id', 'updated_by'],
        'contact_tags' => ['tag_id'],
        'contacts' => ['company_contact_id', 'contact_business_id', 'contact_origin_id', 'country_id', 'created_by', 'currency_id', 'sales_goal_payment_id', 'status_id', 'updated_by', 'user_id'],
        'countries' => ['currency_id'],
        'event_time_logs' => ['event_id'],
        'events' => ['created_by', 'event_type_id', 'opportunity_id', 'sale_id', 'sales_goal_payment_id', 'status_id', 'updated_by', 'user_id'],
        'invoice_attachments' => ['created_by', 'invoice_id'],
        'invoice_item_taxes' => ['invoice_item_id', 'tax_id'],
        'invoice_items' => ['invoice_id', 'product_id'],
        'invoices' => ['contact_id', 'created_by', 'currency_id', 'quote_id', 'sale_id', 'sales_goal_payment_id', 'status_id'],
        'opportunities' => ['contact_id', 'created_by', 'currency_id', 'lost_reason_id', 'sale_id', 'sales_goal_payment_id', 'status_id', 'user_id'],
        'opportunity_tags' => ['tag_id'],
        'payment_methods' => ['created_by'],
        'payments' => ['contact_id', 'created_by', 'currency_id', 'invoice_id', 'payment_method_id', 'sale_id', 'status_id'],
        'permission_groups' => ['parent_id'],
        'permission_profile' => ['profile_id'],
        'permission_user' => ['user_id'],
        'permissions' => ['permission_group_id'],
        'product_tags' => ['tag_id'],
        'product_taxes' => ['tax_id'],
        'products' => ['currency_id'],
        'profile_user' => ['user_id'],
        'quote_item_taxes' => ['quote_item_id', 'tax_id'],
        'quote_items' => ['product_id', 'quote_id'],
        'quotes' => ['contact_id', 'created_by', 'currency_id', 'parent_quote_id', 'sale_id', 'sales_goal_payment_id', 'status_id'],
        'sale_log_reactions' => ['user_id'],
        'sale_logs' => ['created_by', 'updated_by'],
        'sales' => ['contact_id', 'created_by', 'user_id'],
        'sales_goal_payment_users' => ['sales_goal_id', 'user_id'],
        'sales_goal_payments' => ['created_by'],
        'sales_goals' => ['created_by', 'updated_by'],
        'tags' => ['created_by'],
        'taxes' => ['country_id'],
        'user_log_reactions' => ['user_id'],
        'user_logs' => ['created_by', 'updated_by'],
        'users' => ['address_id', 'updated_by'],
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            Schema::table($table, function (Blueprint $blueprint) use ($columns) {
                foreach ($columns as $column) {
                    $blueprint->index($column);
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            Schema::table($table, function (Blueprint $blueprint) use ($columns) {
                foreach ($columns as $column) {
                    $blueprint->dropIndex([$column]);
                }
            });
        }
    }
};
