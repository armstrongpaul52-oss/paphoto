<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    /**
     * Validate and create a newly registered user.
     *
     * @param  array<string, mixed>  $input
     */
    public function create(array $input): User
    {
        $validated = Validator::make($input, [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
            'notify_new_photos' => ['nullable', 'boolean'],
            'cf-turnstile-response' => ['required', 'string', 'max:2048'],
        ], [
            'cf-turnstile-response.required' => __('Please complete the bot challenge.'),
            'cf-turnstile-response.string' => __('The bot challenge response is invalid. Please try again.'),
            'cf-turnstile-response.max' => __('The bot challenge response is invalid. Please try again.'),
        ])->validate();

        if (! $this->verifyTurnstileToken($validated['cf-turnstile-response'])) {
            throw ValidationException::withMessages([
                'cf-turnstile-response' => __('The bot challenge could not be verified. Please try again.'),
            ]);
        }

        return User::create([
            'name' => $input['name'],
            'email' => $input['email'],
            'password' => $input['password'],
            'notify_new_photos' => filter_var($input['notify_new_photos'] ?? false, FILTER_VALIDATE_BOOLEAN),
        ]);
    }

    private function verifyTurnstileToken(string $token): bool
    {
        $siteKey = config('services.turnstile.site_key');
        $secretKey = config('services.turnstile.secret_key');

        if (! is_string($siteKey) || trim($siteKey) === '' || ! is_string($secretKey) || trim($secretKey) === '') {
            return false;
        }

        try {
            $response = Http::asForm()
                ->timeout(10)
                ->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', [
                    'secret' => $secretKey,
                    'response' => $token,
                ]);
        } catch (ConnectionException) {
            return false;
        }

        return $response->successful() && $response->json('success') === true;
    }
}
