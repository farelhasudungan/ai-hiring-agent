<?php

namespace App\Http\Requests;

use App\Models\JobPosting;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A response that the Apps Script of a connected Google Form sends, authenticated
 * by the bearer token of the job posting it belongs to.
 */
class StoreGoogleFormResponseRequest extends FormRequest
{
    private ?JobPosting $jobPosting = null;

    /**
     * Determine if the request carries the token of a connected job posting.
     */
    public function authorize(): bool
    {
        $this->jobPosting = JobPosting::findByGoogleFormToken($this->bearerToken());

        return $this->jobPosting !== null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'response_id' => ['required', 'string', 'max:255'],
            'respondent_email' => ['nullable', 'string', 'email', 'max:255'],
            'answers' => ['present', 'array', 'max:200'],
            'answers.*' => ['array'],
            'answers.*.question' => ['nullable', 'string', 'max:500'],
            'answers.*.answer' => ['nullable', 'string', 'max:20000'],
            'files' => ['nullable', 'array', 'max:5'],
            'files.*' => ['array'],
            'files.*.question' => ['nullable', 'string', 'max:500'],
            'files.*.name' => ['required', 'string', 'max:255'],
            'files.*.mime_type' => ['required', 'string', 'max:255'],
            'files.*.content' => ['required', 'string'],
        ];
    }

    /**
     * The job posting the token belongs to.
     */
    public function jobPosting(): JobPosting
    {
        return $this->jobPosting;
    }

    protected function failedAuthorization(): never
    {
        throw new AuthenticationException('The Google Form token is missing or no longer valid.');
    }
}
