<?php

namespace App\Http\Requests\Event;

use App\DTOs\Event\PlaceDTO;
use App\Models\Event;
use App\Repositories\PlaceRepository;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Ajout ou modification d'un lieu (KAN-117) : nom (unique sans casse ni accents, 100 caractères au plus), adresse
 * facultative, coordonnées GPS facultatives (latitude et longitude en degrés décimaux, toujours ensemble). La modification
 * est complète : un champ facultatif absent ou vide est effacé.
 */
class SavePlaceRequest extends FormRequest
{
    // Le lieu modifié est lu ici (404 s'il n'existe pas) ; le droit est déjà contrôlé par la route (403 avant tout 404)
    public function authorize(PlaceRepository $places): bool
    {
        if ($this->placeId() !== null) {
            $places->find($this->placeId());
        }

        return $this->user()?->can('manageSettings', Event::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'name'      => ['required', 'string', 'max:100', $this->uniqueNameRule(),],
            'address'   => ['nullable', 'string', 'max:255',],
            'latitude'  => ['nullable', 'required_with:longitude', 'numeric', 'between:-90,90',],
            'longitude' => ['nullable', 'required_with:latitude', 'numeric', 'between:-180,180',],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required'           => 'Le nom du lieu est obligatoire.',
            'name.string'             => 'Le nom du lieu doit être un texte.',
            'name.max'                => 'Le nom du lieu ne peut pas dépasser 100 caractères.',
            'address.string'          => 'L\'adresse doit être un texte.',
            'address.max'             => 'L\'adresse ne peut pas dépasser 255 caractères.',
            'latitude.required_with'  => 'Donnez la latitude avec la longitude.',
            'latitude.numeric'        => 'La latitude doit être un nombre.',
            'latitude.between'        => 'La latitude doit être comprise entre -90 et 90.',
            'longitude.required_with' => 'Donnez la longitude avec la latitude.',
            'longitude.numeric'       => 'La longitude doit être un nombre.',
            'longitude.between'       => 'La longitude doit être comprise entre -180 et 180.',
        ];
    }

    public function toDTO(): PlaceDTO
    {
        $latitude = $this->validated('latitude');
        $longitude = $this->validated('longitude');

        return new PlaceDTO(
            id: $this->placeId(),
            name: $this->validated('name'),
            address: $this->validated('address'),
            latitude: $latitude === null ? null : round((float) $latitude, 6),
            longitude: $longitude === null ? null : round((float) $longitude, 6),
        );
    }

    private function placeId(): ?int
    {
        $place = $this->route('place');

        return $place === null ? null : (int) $place;
    }

    // Les espaces autour du nom sont déjà retirés (middleware TrimStrings). « salle paroissiale » est refusé si « Salle
    // paroissiale » existe : la règle `unique` serait sensible à la casse et aux accents
    private function uniqueNameRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && $this->container->make(PlaceRepository::class)->isNameTaken($value, $this->placeId())) {
                $fail('Ce lieu existe déjà.');
            }
        };
    }
}
