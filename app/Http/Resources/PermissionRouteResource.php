<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PermissionRouteResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $uri = (string) $this->uri;

        return [
            'id' => $this->id,
            'method' => $this->method,
            'url' => str_starts_with($uri, '/') ? $uri : '/'.$uri,
            'skip_if_self' => $this->skip_if_self,
            'created_at' => $this->created_at,
        ];
    }
}
