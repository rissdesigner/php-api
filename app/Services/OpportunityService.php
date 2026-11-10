<?php

namespace App\Services;

use App\Enums\StatusLifecycle;
use App\Enums\StatusType;
use App\Enums\TagType;
use App\Models\Contact;
use App\Models\Invoice;
use App\Models\Opportunity;
use App\Models\Product;
use App\Models\Quote;
use App\Models\Sale;
use App\Models\Status;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OpportunityService
{
    public function __construct(
        private SaleService $sales,
        private SequenceService $sequences,
        private SaleLogService $logs,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Opportunity
    {
        return DB::transaction(function () use ($data, $actor): Opportunity {
            $contact = Contact::query()->findOrFail($data['contact_id']);
            $status = $this->resolveStatus($data['status_id']);
            $this->validateLostReason($status, $data['lost_reason_id'] ?? null);

            $sale = isset($data['sale_id'])
                ? Sale::query()->findOrFail($data['sale_id'])
                : $this->sales->openForContact($contact, $actor);

            if ($sale->contact_id !== $contact->id) {
                throw ValidationException::withMessages([
                    'contact_id' => __('The contact does not belong to this sale.'),
                ]);
            }

            $opportunity = Opportunity::query()->create([
                'slug' => $this->sequences->generateFolio('opportunity'),
                'sale_id' => $sale->id,
                'contact_id' => $contact->id,
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'notes' => $data['notes'] ?? null,
                'currency_id' => $data['currency_id'],
                'amount' => $data['amount'],
                'score' => $data['score'] ?? null,
                'user_id' => $data['user_id'],
                'status_id' => $status->id,
                'lost_reason_id' => $status->status === StatusLifecycle::Cancel ? $data['lost_reason_id'] : null,
                'expected_close_date' => $data['expected_close_date'] ?? null,
                'closed_at' => $this->resolveClosedAt($status),
                'created_by' => $actor->id,
            ]);
            $this->syncSaleOwner($sale, $opportunity, $actor);

            if (array_key_exists('tags', $data)) {
                $this->syncTags($opportunity, $data['tags'], $actor, TagType::Opportunity);
            }

            return $opportunity;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Opportunity $opportunity, array $data, User $actor): Opportunity
    {
        return DB::transaction(function () use ($opportunity, $data, $actor): Opportunity {
            $opportunity->fill([
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'notes' => $data['notes'] ?? null,
                'currency_id' => $data['currency_id'],
                'amount' => $data['amount'],
                'score' => $data['score'] ?? null,
                'user_id' => $data['user_id'],
                'expected_close_date' => $data['expected_close_date'] ?? null,
            ]);
            $opportunity->save();
            $this->syncSaleOwner($opportunity->sale, $opportunity, $actor);

            if (array_key_exists('tags', $data)) {
                $this->syncTags($opportunity, $data['tags'], $actor, TagType::Opportunity);
            }

            return $opportunity;
        });
    }

    public function destroy(Opportunity $opportunity, User $actor, string $reason): void
    {
        if ($this->hasCompletedDocument($opportunity)) {
            throw ValidationException::withMessages([
                'status_id' => __('The record cannot be deleted because it has a completed document.'),
            ]);
        }

        DB::transaction(function () use ($opportunity, $actor, $reason): void {
            $this->logs->record(
                $opportunity->sale_id,
                __('Opportunity :opportunity deleted', ['opportunity' => $opportunity->slug]),
                $actor,
                $reason
            );
            $opportunity->update(['deleted_reason' => $reason]);
            $opportunity->delete();
        });
    }

    public function markAsWon(Opportunity $opportunity, User $actor): void
    {
        $won = Status::query()->where('code', 'OPP_WON')->firstOrFail();

        if ((int) $opportunity->status_id === $won->id) {
            return;
        }

        $previous = $opportunity->status;
        $opportunity->update([
            'status_id' => $won->id,
            'lost_reason_id' => null,
            'closed_at' => $this->resolveClosedAt($won),
        ]);
        $this->logs->recordStatusChange($opportunity->sale_id, $previous, $won, $actor);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateStatus(Opportunity $opportunity, array $data, User $actor): Opportunity
    {
        return DB::transaction(function () use ($opportunity, $data, $actor): Opportunity {
            $previous = $opportunity->status;
            $status = $this->resolveStatus($data['status_id']);
            $this->validateLostReason($status, $data['lost_reason_id'] ?? null);
            $statusChanged = (int) $opportunity->status_id !== $status->id;

            if ($statusChanged && $previous?->status === StatusLifecycle::Completed && $opportunity->hasBlockingInvoice()) {
                throw ValidationException::withMessages([
                    'status_id' => __('The status cannot be changed while there is an active invoice.'),
                ]);
            }

            $opportunity->fill([
                'status_id' => $status->id,
                'lost_reason_id' => $status->status === StatusLifecycle::Cancel ? $data['lost_reason_id'] : null,
                'closed_at' => $this->resolveClosedAt($status),
            ]);
            $opportunity->save();

            if ($statusChanged) {
                $this->logs->recordStatusChange($opportunity->sale_id, $previous, $status, $actor);
            }

            return $opportunity;
        });
    }

    /**
     * The opportunity seller owns the sale. A sale opened in this same request takes the seller
     * without a log, since it never had a previous owner the team worked with.
     */
    private function syncSaleOwner(Sale $sale, Opportunity $opportunity, User $actor): void
    {
        if ((int) $sale->user_id === (int) $opportunity->user_id) {
            return;
        }

        $previous = $sale->user;
        $sale->update(['user_id' => $opportunity->user_id]);

        if ($sale->wasRecentlyCreated) {
            return;
        }

        $this->logs->record($sale->id, __('Owner changed from :previous to :next', [
            'previous' => $previous?->name ?? '-',
            'next' => $opportunity->user()->value('name'),
        ]), $actor);
    }

    private function hasCompletedDocument(Opportunity $opportunity): bool
    {
        $completed = fn (Builder $status) => $status->lifecycle(StatusLifecycle::Completed);

        return $opportunity->status()->lifecycle(StatusLifecycle::Completed)->exists()
            || Quote::query()->where('sale_id', $opportunity->sale_id)->whereHas('status', $completed)->exists()
            || Invoice::query()->where('sale_id', $opportunity->sale_id)->whereHas('status', $completed)->exists();
    }

    private function resolveStatus(int $statusId): Status
    {
        $status = Status::query()->findOrFail($statusId);

        if ($status->type !== StatusType::Opportunity) {
            throw ValidationException::withMessages([
                'status_id' => __('The selected status is invalid for an opportunity.'),
            ]);
        }

        return $status;
    }

    private function validateLostReason(Status $status, mixed $lostReasonId): void
    {
        if ($status->status === StatusLifecycle::Cancel && empty($lostReasonId)) {
            throw ValidationException::withMessages([
                'lost_reason_id' => __('The lost reason is required when the opportunity is lost.'),
            ]);
        }

        if ($status->status !== StatusLifecycle::Cancel && ! empty($lostReasonId)) {
            throw ValidationException::withMessages([
                'lost_reason_id' => __('The lost reason is only allowed when the opportunity is lost.'),
            ]);
        }
    }

    /**
     * @param  list<mixed>  $names
     */
    public function syncTags(Contact|Opportunity|Product $owner, array $names, User $actor, TagType $type): void
    {
        $ids = [];

        foreach ($names as $name) {
            if (! is_string($name)) {
                continue;
            }

            $normalized = trim($name);
            $key = mb_strtolower($normalized);

            if ($key === '' || isset($ids[$key])) {
                continue;
            }

            $tag = Tag::query()
                ->where('type', $type)
                ->whereRaw('LOWER(name) = ?', [$key])
                ->first();

            if ($tag === null) {
                $tag = Tag::query()->create([
                    'name' => $normalized,
                    'name_spanish' => $normalized,
                    'type' => $type,
                    'created_by' => $actor->id,
                ]);
            }

            $ids[$key] = $tag->id;
        }

        $owner->tags()->sync(array_values($ids));
    }

    private function resolveClosedAt(Status $status): ?Carbon
    {
        if (in_array($status->status, [StatusLifecycle::Completed, StatusLifecycle::Cancel], true)) {
            return now();
        }

        return null;
    }
}
