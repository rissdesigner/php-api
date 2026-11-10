<?php

namespace App\Enums;

enum AssistantTool: string
{
    case SearchRecords = 'search_records';
    case TopCustomers = 'top_customers';
    case OverdueCustomers = 'overdue_customers';

    /**
     * What the router reads to decide which tool answers a question.
     */
    public function description(): string
    {
        return match ($this) {
            self::SearchRecords => 'Semantic search over the notes, events (calls, meetings, emails) and PDF documents '
                .'(contracts, proposals) of the contacts. Use it for what was said, asked, agreed, promised or written. '
                .'`query` is a standalone search query in the language of the question, with follow-up references resolved. '
                .'`contact_name` is the contact or company the question is about, or null.',
            self::TopCustomers => 'Customers ranked by invoiced and paid amounts in MXN. Use it for best customers or who bought the most. '
                .'Set `date_from` and `date_to` (YYYY-MM-DD) only when the question names a period. `limit` defaults to 5.',
            self::OverdueCustomers => 'Customers with overdue invoices (debtors) and their overdue balance in MXN as of today. '
                .'`limit` defaults to 20.',
        };
    }
}
