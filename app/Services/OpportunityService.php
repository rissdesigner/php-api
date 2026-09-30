<?php

namespace App\Services;

use App\Enums\LogPriority;
use App\Enums\LogVisibility;
use App\Enums\StatusLifecycle;
use App\Enums\StatusType;
use App\Enums\TagType;
use App\Models\Contact;
use App\Models\Opportunity;
use App\Models\Sale;
use App\Models\SaleLog;
use App\Models\Status;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OpportunityService
{
    public function __construct(
        private SaleService $sales,
        private SequenceService $sequences,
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

            if (array_key_exists('tags', $data)) {
                $this->syncTags($opportunity, $data['tags'], $actor, TagType::Opportunity);
            }

            return $opportunity;
        });
    }

    public function destroy(Opportunity $opportunity): void
    {
        $opportunity->delete();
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

            $opportunity->fill([
                'status_id' => $status->id,
                'lost_reason_id' => $status->status === StatusLifecycle::Cancel ? $data['lost_reason_id'] : null,
                'closed_at' => $this->resolveClosedAt($status),
            ]);
            $opportunity->save();

            if ($statusChanged) {
                $oldName = $previous?->localizedName($actor->language) ?? '-';
                $newName = $status->localizedName($actor->language);

                SaleLog::query()->create([
                    'sale_id' => $opportunity->sale_id,
                    'name' => "{$oldName} => {$newName}",
                    'type' => LogVisibility::Public,
                    'priority' => LogPriority::Medium,
                    'created_by' => $actor->id,
                    'updated_by' => $actor->id,
                ]);
            }

            return $opportunity;
        });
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
    public function syncTags(Contact|Opportunity $owner, array $names, User $actor, TagType $type): void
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
