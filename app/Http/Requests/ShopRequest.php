<?php

namespace App\Http\Requests;

use App\Models\Shop;
use App\Support\MalaysiaStates;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ShopRequest extends FormRequest
{
    /**
     * Tidy the area before checking it ("  bukit   Bintang " -> "bukit Bintang").
     */
    protected function prepareForValidation(): void
    {
        if ($this->has('area')) {
            $this->merge(['area' => Str::squish((string) $this->input('area'))]);
        }
        if ($this->has('link')) {
            $this->merge(['link' => trim((string) $this->input('link')) ?: null]);
        }
        // Opening hours: tidy spaces on each line and drop empty lines.
        if (is_string($hours = $this->input('opening_hours'))) {
            $lines = array_filter(array_map(fn ($line) => Str::squish($line), preg_split('/\R/u', $hours)), fn ($line) => $line !== '');
            $this->merge(['opening_hours' => $lines !== [] ? implode("\n", $lines) : null]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $b = Shop::BOUNDS;

        $rules = [
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:1000'],
            'opening_hours' => ['nullable', 'string', 'max:500'],
            'address' => ['required', 'string', 'max:255'],
            'state' => ['required', Rule::in(Shop::STATES)],
            'area' => ['required', 'string', 'max:100'],
            // Only web links: a "javascript:" link would run when clicked.
            'link' => ['nullable', 'string', 'max:2048', 'url:http,https'],
            'latitude' => ['required', 'numeric', "between:{$b['south']},{$b['north']}"],
            'longitude' => ['required', 'numeric', "between:{$b['west']},{$b['east']}"],
        ];

        // Adding a shop: the form's one-time token (see ShopController::store).
        if ($this->isMethod('post')) {
            $rules['form_token'] = ['required', 'uuid'];
        }

        return $rules;
    }

    /**
     * Checks that run after the rules pass.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                // The same form sent again: it was already saved, and the controller says so.
                if ($this->isMethod('post') && Shop::where('form_token', $this->input('form_token'))->exists()) {
                    return;
                }

                // The chosen state must match where the pin is. Within ~1.5 km of a
                // border is accepted: the borders are slightly simplified.
                $lat = (float) $this->input('latitude');
                $lng = (float) $this->input('longitude');
                $pinState = MalaysiaStates::at($lat, $lng);
                $chosen = $this->input('state');
                if ($pinState !== null && $pinState !== $chosen && MalaysiaStates::distanceKm($chosen, $lat, $lng) > 1.5) {
                    $validator->errors()->add('state', "The pin is in {$pinState}, but the state says {$chosen}. Choose {$pinState}, or move the pin.");

                    return;
                }

                $duplicate = Shop::findDuplicate(
                    $this->input('name'),
                    (float) $this->input('latitude'),
                    (float) $this->input('longitude'),
                    $this->route('shop')?->id,
                );

                if ($duplicate) {
                    $validator->errors()->add('name', "“{$duplicate->name}” is already on the map at this spot.");
                }
            },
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
            'state.required' => 'Choose the state.',
            'state.in' => 'Choose a state from the list.',
            'area.required' => 'Enter the area, e.g. Bukit Bintang or Puchong.',
            'link.url' => 'The link must be a web address starting with http:// or https://.',
            'form_token.required' => 'This form is out of date. Reload the page and try again.',
            'form_token.uuid' => 'This form is out of date. Reload the page and try again.',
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
