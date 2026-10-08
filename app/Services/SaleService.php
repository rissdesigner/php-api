<?php

namespace App\Services;

use App\Models\Contact;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class SaleService
{
    public function __construct(private SequenceService $sequences) {}

    public function openForContact(Contact $contact, User $actor): Sale
    {
        return DB::transaction(function () use ($contact, $actor): Sale {
            return Sale::query()->create([
                'slug' => $this->sequences->generateFolio('sale'),
                'contact_id' => $contact->id,
                'user_id' => $contact->user_id,
                'created_by' => $actor->id,
            ]);
        });
    }
}
