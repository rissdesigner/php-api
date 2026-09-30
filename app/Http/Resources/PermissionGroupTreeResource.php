<?php

namespace App\Http\Resources;

use App\Enums\Language;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PermissionGroupTreeResource extends JsonResource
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
            'sort_order' => $this->sort_order,
            'permissions' => PermissionTreeItemResource::collection($this->whenLoaded('permissions')),
            'children' => self::collection($this->whenLoaded('children')),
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
