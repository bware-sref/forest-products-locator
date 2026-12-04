<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;

class UpdateMillRequest extends AbstractMillRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return parent::baseRules();
    }

    protected function prepareForValidation(): void
    {
        $this->mergeSubmitterIp();
        $this->mergeStatus();
        $this->handleMailingAddress();
    }
}
