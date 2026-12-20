<?php

use App\Models\AiProviderSetting;
use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\ChatConversation;
use App\Models\Company;
use App\Models\JobPosting;
use App\Models\User;
use App\Services\Ai\AiProviderManager;
use App\Services\Ai\AiService;
use App\Services\Ai\Data\ChatTurn;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(LazilyRefreshDatabase::class);

const SENOPATI_URL = 'https://senopati.lab-alpro.com/llm-gateway/v1';

beforeEach(function () {
    Http::preventStrayRequests();
    config()->set('ai.default', ['provider' => 'senopati', 'model' => 'qwen3:14b', 'api_key' => 'default-key']);
});

function fakeSenopati(string $content): void
{
    Http::fake([SENOPATI_URL.'/chat/completions' => Http::response([
        'model' => 'qwen3:14b',
        'choices' => [['message' => ['content' => $content], 'finish_reason' => 'stop']],
    ])]);
}

test('a company without a provider chats with the default model', function () {
    $user = User::factory()->create(['role' => 'hr']);
    $conversation = ChatConversation::factory()->create(['company_id' => $user->company_id, 'user_id' => $user->id]);
    fakeSenopati('Halo!');

    $this->actingAs($user)->get(route('chat.index'))->assertOk()
        ->assertSee('Senopati · qwen3:14b')->assertDontSee('before using the chat');

    $response = $this->actingAs($user)->postJson(route('chat.messages.store', $conversation), ['message' => 'halo', 'ai_setting_id' => null])->assertOk();

    expect($response->streamedContent())->toContain('Halo!')->toContain('event: done');
    Http::assertSent(fn (Request $request) => $request->header('Authorization')[0] === 'Bearer default-key' && $request['model'] === 'qwen3:14b');
    $this->assertDatabaseCount('ai_provider_settings', 0);
});

test('a company without a provider screens candidates with the default model', function () {
    Storage::fake('local');
    $user = User::factory()->create(['role' => 'hr']);
    $job = JobPosting::factory()->for($user->company, 'company')->create();
    $application = Application::factory()->create(['company_id' => $user->company_id, 'job_id' => $job->id, 'status' => 'received']);
    ApplicationDocument::factory()->for($application)->create(['type' => 'resume', 'parsing_status' => 'success', 'parsed_text' => 'PHP developer']);
    fakeSenopati(json_encode(['score' => 82, 'recommendation' => 'shortlist', 'summary' => 'Good fit.', 'strengths' => ['PHP'], 'gaps' => []]));

    $this->actingAs($user)->post(route('job-postings.screening.store', $job), ['application_ids' => [$application->id]])
        ->assertSessionHasNoErrors();

    expect($application->fresh()->latest_match_score)->toBe(82)
        ->and($application->aiScreenings()->sole()->model_name)->toBe('qwen3:14b');
});

test('a company with its own provider never uses the default, even when its provider fails', function () {
    $company = Company::factory()->create();
    AiProviderSetting::factory()->for($company)->create();
    Http::fake(['https://api.openai.com/*' => Http::response([], 500)]);

    expect(fn () => app(AiService::class)->complete($company, '', 'Hi'))->toThrow('The provider is unavailable right now.');

    Http::assertSentCount(1);
});

test('the settings page lists the default without its key or edit actions', function () {
    $user = User::factory()->create(['role' => 'hr']);

    $this->actingAs($user)->get(route('settings.ai.edit'))->assertOk()
        ->assertSee('Senopati · qwen3:14b (default)')->assertSee('Used first')->assertSee('Set up AI provider')
        ->assertDontSee('default-key')->assertDontSee('Save settings')->assertDontSee('Remove');

    AiProviderSetting::factory()->for($user->company)->create();

    $this->actingAs($user)->get(route('settings.ai.edit'))->assertOk()
        ->assertSeeInOrder(['OpenAI · gpt-4o-mini', 'Used first', 'Senopati · qwen3:14b (default)', 'Used only when picked in the chat', 'Use first']);
});

test('hr puts the default before the company provider and back', function () {
    $user = User::factory()->create(['role' => 'hr']);
    AiProviderSetting::factory()->for($user->company)->create();
    Http::fake([
        SENOPATI_URL.'/*' => Http::response(['choices' => [['message' => ['content' => 'from default']]]]),
        'https://api.openai.com/*' => Http::response(['choices' => [['message' => ['content' => 'from openai']]]]),
    ]);
    $answer = fn (): string => app(AiService::class)->complete($user->company->fresh(), '', 'Hi')->text;

    $this->actingAs($user)->put(route('settings.ai.default'), ['first' => 1])->assertRedirectToRoute('settings.ai.edit');
    expect($answer())->toBe('from default');
    $this->actingAs($user->fresh())->get(route('settings.ai.edit'))->assertSeeInOrder(['Senopati', 'Used first', 'OpenAI', 'Fallback 1']);

    $this->actingAs($user->fresh())->put(route('settings.ai.default'), ['first' => 0])->assertSessionHasNoErrors();
    expect($answer())->toBe('from openai');
});

test('the company provider takes over when a default used first fails', function () {
    $company = Company::factory()->create(['prefers_default_ai' => true]);
    AiProviderSetting::factory()->for($company)->create();
    Http::fake([
        SENOPATI_URL.'/*' => Http::response([], 500),
        'https://api.openai.com/*' => Http::response(['choices' => [['message' => ['content' => 'from openai']]]]),
    ]);

    expect(app(AiService::class)->complete($company, '', 'Hi')->text)->toBe('from openai');
});

test('viewers cannot change which provider is used first', function () {
    $viewer = User::factory()->create(['role' => 'viewer']);

    $this->actingAs($viewer)->put(route('settings.ai.default'), ['first' => 1])->assertForbidden();

    expect($viewer->company->fresh()->prefers_default_ai)->toBeFalse();
});

test('the recruiter can pick the default in the chat next to the company provider', function () {
    $user = User::factory()->create(['role' => 'hr']);
    $own = AiProviderSetting::factory()->for($user->company)->create();
    $conversation = ChatConversation::factory()->create(['company_id' => $user->company_id, 'user_id' => $user->id]);
    fakeSenopati('Halo!');

    $this->actingAs($user)->get(route('chat.index'))->assertOk()
        ->assertSeeInOrder(['<option value="'.$own->id.'"', '<option value="0"'], false)
        ->assertDontSee('<option value="0" selected', false);
    $this->actingAs($user)->get(route('chat.index', ['ai_setting_id' => 0]))->assertSee('<option value="0" selected', false);

    $response = $this->actingAs($user)->postJson(route('chat.messages.store', $conversation), ['message' => 'halo', 'ai_setting_id' => '0'])->assertOk();

    expect($response->streamedContent())->toContain('Halo!');
    Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'openai.com'));
});

test('the default cannot be picked when it has no key', function () {
    config()->set('ai.default.api_key', null);
    $user = User::factory()->create(['role' => 'hr']);
    AiProviderSetting::factory()->for($user->company)->create();

    $this->actingAs($user)->postJson(route('chat.store'), ['message' => 'halo', 'ai_setting_id' => 0])
        ->assertJsonValidationErrors('ai_setting_id');
});

test('senopati requests turn thinking off', function (Closure $call) {
    Http::fake([SENOPATI_URL.'/chat/completions' => fn (Request $request) => $request->data()['stream'] ?? false
        ? Http::response("data: {\"choices\":[{\"delta\":{\"content\":\"Hi\"}}]}\n\ndata: [DONE]\n\n")
        : Http::response(['choices' => [['message' => ['content' => 'Hi']]]])]);

    $call(app(AiProviderManager::class)->driver('senopati'));

    Http::assertSent(fn (Request $request) => $request['reasoning_effort'] === 'none' && $request['max_tokens'] === 50);
})->with([
    'complete' => [fn ($driver) => $driver->complete('', 'Hi', 'qwen3:14b', 'k', 50)],
    'chat' => [fn ($driver) => $driver->chat('', [ChatTurn::user('Hi')], [], 'qwen3:14b', 'k', 50)],
    'stream' => [fn ($driver) => iterator_to_array($driver->stream('', 'Hi', 'qwen3:14b', 'k', 50))],
]);

test('senopati lists chat models only', function () {
    Http::fake([SENOPATI_URL.'/models' => Http::response(['data' => [
        ['id' => 'qwen3:14b'], ['id' => 'embeddinggemma:latest'], ['id' => 'dimavz/whisper-tiny:latest'], ['id' => 'gpt-oss:20b'],
    ]])]);

    expect(app(AiProviderManager::class)->driver('senopati')->listModels('k'))->toBe(['gpt-oss:20b', 'qwen3:14b']);
});
