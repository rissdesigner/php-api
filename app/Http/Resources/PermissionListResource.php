<?php

namespace App\Http\Resources;

use App\Enums\Language;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PermissionListResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'group' => $this->localizedGroup($request),
            'name' => $this->localized($request, $this->name, $this->name_es),
            'description' => $this->localized($request, $this->description, $this->description_es),
            'sort_order' => $this->sort_order,
            'created_at' => $this->created_at,
            'users_count' => $this->users_count,
        ];
    }

    private function localizedGroup(Request $request): ?string
    {
        $group = $this->group;

        if ($group === null) {
            return null;
        }

        return $this->localized($request, $group->name, $group->name_es);
    }

    private function localized(Request $request, ?string $english, ?string $spanish): ?string
    {
        if ($request->user()?->language === Language::Spanish && filled($spanish)) {
            return $spanish;
        }

        return $english;
    }
}
