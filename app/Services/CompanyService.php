<?php

namespace App\Services;

use App\Models\Company;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class CompanyService
{
    public function __construct(private AddressService $addresses) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function store(array $data, User $actor): Company
    {
        return DB::transaction(
            fn (): Company => Company::query()->create($this->attributes($data, $actor))
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Company $company, array $data, User $actor): Company
    {
        return DB::transaction(function () use ($company, $data, $actor): Company {
            $company->fill($this->attributes($data, $actor, $company));
            $company->save();

            return $company;
        });
    }

    public function destroy(Company $company): void
    {
        if ($company->users()->exists()) {
            throw ValidationException::withMessages([
                'company' => __('This company cannot be deleted because it has users assigned.'),
            ]);
        }

        $this->deleteStoredImage($company);
        Storage::disk('public')->deleteDirectory('companies/'.$company->id);
        $company->delete();
    }

    public function storeImage(Company $company, UploadedFile $file): Company
    {
        $path = sprintf(
            'companies/%d/%s_image.%s',
            $company->id,
            now()->format('Y-m-d'),
            $file->guessExtension() ?: $file->extension()
        );

        $this->deleteStoredImage($company);
        Storage::disk('public')->putFileAs(dirname($path), $file, basename($path));
        $company->update(['image' => $path]);

        return $company;
    }

    public function deleteImage(Company $company): Company
    {
        $this->deleteStoredImage($company);
        $company->update(['image' => null]);

        return $company;
    }

    private function deleteStoredImage(Company $company): void
    {
        if ($company->image) {
            Storage::disk('public')->delete($company->image);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data, User $actor, ?Company $company = null): array
    {
        $attributes = collect($data)->only([
            'slug',
            'name',
            'legal_name',
            'tax_id',
            'contact_business_id',
            'phone',
            'email',
            'contact_name',
            'bank_name',
            'bank_account',
            'bank_clabe',
            'description',
        ])->all();

        if ($company === null || array_key_exists('address', $data)) {
            $attributes['address_id'] = $this->addresses->sync($data['address'] ?? null, $company?->address_id, $actor);
        }

        return $attributes;
    }
}
