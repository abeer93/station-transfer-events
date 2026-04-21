<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class StoreTransferEventsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'events' => ['required', 'array', 'min:1'],
            'events.*.event_id' => ['required', 'string'],
            'events.*.station_id' => ['required', 'string'],
            'events.*.amount' => ['required', 'numeric', 'min:0'],
            'events.*.status' => ['required', 'string'],
            'events.*.created_at' => ['required', 'date'],
        ];
    }

    public function messages(): array
    {
        return [
            'events.required' => 'The events array is required.',
            'events.array' => 'Events must be an array.',
            'events.min' => 'At least one event is required.',
            'events.*.event_id.required' => 'Each event must have an event_id.',
            'events.*.station_id.required' => 'Each event must have a station_id.',
            'events.*.amount.required' => 'Each event must have an amount.',
            'events.*.amount.numeric' => 'Amount must be a number.',
            'events.*.amount.min' => 'Amount must be a non-negative number.',
            'events.*.status.required' => 'Each event must have a status.',
            'events.*.created_at.required' => 'Each event must have a created_at timestamp.',
            'events.*.created_at.date' => 'created_at must be a valid ISO 8601 date.',
        ];
    }

    /**
     * Return JSON 400 on validation failure (fail-fast strategy).
     */
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(
            response()->json([
                'error' => 'Validation failed',
                'messages' => $validator->errors()->toArray(),
            ], 400)
        );
    }
}
