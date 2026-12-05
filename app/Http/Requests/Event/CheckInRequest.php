<?php

namespace App\Http\Requests\Event;

use App\DTOs\Event\CheckInDTO;
use Illuminate\Foundation\Http\FormRequest;

class CheckInRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // `bail` et la borne avant `exists` : sous PostgreSQL, une valeur hors de `bigint` finirait en erreur 500
            'user_id' => ['required', 'bail', 'integer', 'min:1', 'max:999999999999999999', 'exists:users,id',],
        ];
    }

    public function toDTO(): CheckInDTO
    {
        return new CheckInDTO(
            eventId: (int) $this->route('event'),
            userId: $this->integer('user_id'),
            dateIn: now(),
        );
    }
}
