<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreGenerationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'prompt' => ['required', 'string', 'min:1', 'max:4000'],
            'size' => ['required', 'string', 'in:1024x1024,1536x1024,1024x1536'],
            'quality' => ['required', 'string', 'in:low,medium,high'],
            'reference_images' => ['nullable', 'array', 'max:4'],
            'reference_images.*' => ['required', 'string', 'url:http,https', 'max:2048'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $refs = collect($this->input('reference_images', []))
            ->filter(fn ($url) => is_string($url) && trim($url) !== '')
            ->map(fn (string $url) => trim($url))
            ->values()
            ->all();

        $this->merge([
            'prompt' => is_string($this->input('prompt')) ? trim($this->input('prompt')) : $this->input('prompt'),
            'reference_images' => $refs,
        ]);
    }
}
