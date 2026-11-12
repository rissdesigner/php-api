<?php

namespace App\Concerns;

use App\Enums\Language;

trait HasLocalizedName
{
    public function localizedName(?Language $language): string
    {
        // Some catalogs leave the Spanish name empty; the English name stands in for it.
        return $language === Language::Spanish ? ($this->name_spanish ?: $this->name) : $this->name;
    }
}
