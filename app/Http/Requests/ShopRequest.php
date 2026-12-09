<?php

namespace App\Http\Requests;

use App\Models\Shop;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ShopRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $b = Shop::BOUNDS;

        return [
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:1000'],
            'address' => ['required', 'string', 'max:255'],
            'latitude' => ['required', 'numeric', "between:{$b['south']},{$b['north']}"],
            'longitude' => ['required', 'numeric', "between:{$b['west']},{$b['east']}"],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'latitude.required' => 'Pin the shop on the map.',
            'longitude.required' => 'Pin the shop on the map.',
            'latitude.between' => 'The pin must be inside Malaysia.',
            'longitude.between' => 'The pin must be inside Malaysia.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'shop name',
            'address' => 'location',
        ];
    }
}
