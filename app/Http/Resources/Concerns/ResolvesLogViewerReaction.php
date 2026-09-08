<?php

namespace App\Http\Resources\Concerns;

use Illuminate\Http\Request;

trait ResolvesLogViewerReaction
{
    protected function viewerReactionValue(Request $request): ?string
    {
        if (! $this->relationLoaded('reactions') || ! $request->user()) {
            return null;
        }

        $reaction = $this->reactions->firstWhere('user_id', $request->user()->id);

        return $reaction?->reaction?->value;
    }
}
