<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesReportPeriod;
use Illuminate\Foundation\Http\FormRequest;

class ReportAsOfRequest extends FormRequest
{
    use ValidatesReportPeriod;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [...$this->periodRules(), ...$this->asOfRules()];
    }
}
