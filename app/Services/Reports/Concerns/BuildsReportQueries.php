<?php

namespace App\Services\Reports\Concerns;

use App\Enums\StatusLifecycle;
use App\Models\Status;
use Illuminate\Database\Eloquent\Builder;

/**
 * Pieces shared by the report services: sorting of report rows, money formatting, the draft rule and the
 * relations the list resources of the expanded rows need.
 */
trait BuildsReportQueries
{
    /**
     * PostgreSQL array literal of the draft status ids, resolved once per report.
     */
    private ?string $draftStatusIds = null;

    /**
     * Relations of QuoteListResource, as in GET /quotes.
     */
    private const QUOTE_RELATIONS = ['sale:id,slug,user_id', 'sale.user:id,name,login', 'contact:id,name', 'parentQuote:id,slug', 'status', 'currency', 'createdBy:id,name,login'];

    /**
     * Relations of OpportunityListResource, as in GET /opportunities.
     */
    private const OPPORTUNITY_RELATIONS = ['sale:id,slug,user_id', 'sale.user:id,name,login', 'contact:id,name', 'user:id,name,login', 'status', 'currency'];

    /**
     * Relations of EventListResource.
     */
    private const EVENT_RELATIONS = ['contact:id,name', 'user:id,name,login', 'sale:id,slug,user_id', 'sale.user:id,name,login', 'eventType', 'status'];

    /**
     * Orders by a column of the report rows with nulls last, then by id so pages are stable.
     *
     * @param  Builder<*>  $query
     */
    private function sortNullsLast(Builder $query, string $table, string $column, string $direction): void
    {
        $direction = $direction === 'asc' ? 'ASC' : 'DESC';

        $query->orderByRaw($query->getQuery()->getGrammar()->wrap("{$table}.{$column}")." {$direction} NULLS LAST")
            ->orderByDesc("{$table}.id");
    }

    /**
     * SQL condition that the record of $table has a draft status: a new contact, a prospecting opportunity, a
     * pending event, or a draft quote, invoice or payment. The reports leave drafts out of their counts and
     * amounts and only list them in the detail. Never null, so `NOT` keeps the records without a status.
     *
     * @return array{0: string, 1: list<string>}
     */
    private function draftCondition(string $table): array
    {
        // Resolved before building the query, like OpportunityFollowUpReport::statusIds(): as a subquery,
        // PostgreSQL joins `statuses` again for every row. A deleted draft status still marks its records.
        $this->draftStatusIds ??= '{'.Status::withTrashed()->lifecycle(StatusLifecycle::Draft)->pluck('id')->implode(',').'}';

        return ["COALESCE({$table}.status_id = ANY(?::bigint[]), false)", [$this->draftStatusIds]];
    }

    private function decimal(mixed $value): string
    {
        return number_format(round((float) $value, 2), 2, '.', '');
    }
}
