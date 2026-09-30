<?php

namespace App\Concerns;

use App\Enums\Language;

trait HasLocalizedName
{
    public function localizedName(?Language $language): string
    {
        return $language === Language::Spanish ? $this->name_spanish : $this->name;
    }
}
