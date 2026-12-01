<?php

namespace App\Concerns;

use Illuminate\Contracts\Validation\ValidationRule;

trait PhotoValidationRules
{
    /**
     * Get the validation rules used to validate an uploaded image file.
     *
     * @return array<int, ValidationRule|array<mixed>|string>
     */
    protected function uploadedPhotoRules(): array
    {
        return [
            'required',
            'file',
            'image',
            'mimes:'.implode(',', config('portfolio.uploads.extensions')),
            'max:'.config('portfolio.uploads.max_size_kb'),
        ];
    }

    /**
     * Get the validation rules used to validate the title and description of an image.
     *
     * @return array<string, array<int, ValidationRule|array<mixed>|string>>
     */
    protected function photoDetailRules(string $prefix = ''): array
    {
        return [
            $prefix.'title' => ['required', 'string', 'max:255'],
            $prefix.'description' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
