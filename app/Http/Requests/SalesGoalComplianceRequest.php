<?php

namespace App\Http\Requests;

class SalesGoalComplianceRequest extends SalesGoalSummaryRequest
{
    /**
     * Anyone with the route sees their own progress; the progress of another seller needs the summary permission.
     */
    public function authorize(): bool
    {
        return $this->userId() === $this->user()->id || $this->user()->hasPermission('SALES_GOALS_SUMMARY');
    }

    public function userId(): int
    {
        return $this->has('user_id') ? $this->integer('user_id') : $this->user()->id;
    }
}
