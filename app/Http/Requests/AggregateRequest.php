<?php

namespace App\Http\Requests;

use App\DataTransferObjects\AggregateRequestDto;
use App\Models\Farm;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Form Request for validating aggregate query parameters
 */
class AggregateRequest extends FormRequest
{
    /**
     * Admin can see every farm; owners and peternaks only their own.
     */
    public function authorize(): bool
    {
        $user = $this->user();
        $farm = Farm::find($this->integer('farm_id'));

        // An unknown farm is reported by the validation rules.
        if ((int) $user->role_id === 1 || ! $farm) {
            return true;
        }

        return in_array($user->user_id, [$farm->owner_id, $farm->peternak_id]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'farm_id' => ['required', 'integer', 'exists:farms,farm_id'],
            'date' => ['required', 'date_format:Y-m-d'],
            'range' => ['required', 'in:1_day,1_week,1_month,6_months'],
        ];
    }

    /**
     * Convert validated request to DTO
     */
    public function dto(): AggregateRequestDto
    {
        $validated = $this->validated();

        return new AggregateRequestDto(
            farmId: (int) $validated['farm_id'],
            date: $validated['date'],
            range: $validated['range']
        );
    }
}
