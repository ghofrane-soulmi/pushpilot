<?php

namespace App\Http\Requests\Projects;

use App\Domain\Notifications\Enums\ChannelType;
use App\Domain\Notifications\Enums\NotificationEvent;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class NotificationChannelRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('target'))) {
            $this->merge(['target' => trim($this->input('target'))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(ChannelType::class)],
            'target' => ['required', 'string', 'max:500', function (string $attribute, mixed $value, Closure $fail): void {
                $type = ChannelType::tryFrom((string) $this->input('type'));

                if ($type !== null && (! is_string($value) || ! $type->isValidTarget($value))) {
                    $fail($type->targetHint().' is required.');
                }
            }],
            'events' => ['required', 'array', 'min:1'],
            'events.*' => ['required', 'distinct', Rule::enum(NotificationEvent::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'events.required' => 'Choose at least one event.',
            'events.min' => 'Choose at least one event.',
        ];
    }
}
