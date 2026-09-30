<?php

namespace App\Http\Resources;

use App\Enums\Language;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PermissionTreeItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name' => $this->localized($request, $this->name, $this->name_es),
            'description' => $this->localized($request, $this->description, $this->description_es),
            'sort_order' => $this->sort_order,
        ];
    }

    private function localized(Request $request, ?string $english, ?string $spanish): ?string
    {
        if ($request->user()?->language === Language::Spanish && filled($spanish)) {
            return $spanish;
        }

        return $english;
    }
}
