<?php

use App\Models\AiProviderSetting;
use App\Models\ChatConversation;
use App\Models\Company;
use App\Models\User;
use App\Services\Ai\AiService;
use App\Services\Ai\Exceptions\AiProviderException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
});

function companyWithTwoProviders(): Company
{
    $company = Company::factory()->create();
    AiProviderSetting::factory()->for($company)->forProvider('openai', 'gpt-4o-mini')->create(['api_key' => 'openai-key']);
    AiProviderSetting::factory()->for($company)->forProvider('claude', 'claude-haiku-5-5')->create(['api_key' => 'claude-key']);

    return $company;
}

function openAiReply(string $text): array
{
    return ['model' => 'gpt-4o-mini', 'choices' => [['message' => ['content' => $text]]]];
}

function claudeReply(string $text): array
{
    return ['model' => 'claude-haiku-5-5', 'content' => [['type' => 'text', 'text' => $text]]];
}

test('complete switches to the next provider when the first one fails', function () {
    $company = companyWithTwoProviders();
    Http::fake([
        'https://api.openai.com/*' => Http::response([], 500),
        'https://api.anthropic.com/*' => Http::response(claudeReply('from claude')),
    ]);

    $response = app(AiService::class)->complete($company, '', 'Hi');

    expect($response->text)->toBe('from claude');
    Http::assertSentCount(2);
});

test('complete does not call the next provider when the first one works', function () {
    $company = companyWithTwoProviders();
    Http::fake(['https://api.openai.com/*' => Http::response(openAiReply('from openai'))]);

    expect(app(AiService::class)->complete($company, '', 'Hi')->text)->toBe('from openai');
    Http::assertSentCount(1);
});

test('the last error is thrown when every provider fails', function () {
    $company = companyWithTwoProviders();
    Http::fake([
        'https://api.openai.com/*' => Http::response([], 429),
        'https://api.anthropic.com/*' => Http::response([], 401),
    ]);

    expect(fn () => app(AiService::class)->complete($company, '', 'Hi'))
        ->toThrow(AiProviderException::class, 'The provider rejected the API key.');
});

test('a company without providers gets a clear error', function () {
    expect(fn () => app(AiService::class)->complete(Company::factory()->create(), '', 'Hi'))
        ->toThrow(DomainException::class, 'has not configured an AI provider');
});

test('chat tries the preferred setting first and falls back to the others', function () {
    $company = companyWithTwoProviders();
    $claude = $company->aiProviderSettings()->where('provider', 'claude')->sole();
    Http::fake([
        'https://api.anthropic.com/*' => Http::response([], 503),
        'https://api.openai.com/*' => Http::response(openAiReply('from openai')),
    ]);

    $response = app(AiService::class)->chat($company, '', [], [], 100, $claude->id);

    expect($response->text)->toBe('from openai');
    expect(collect(Http::recorded())->map(fn (array $pair): string => $pair[0]->url())->all())
        ->toBe(['https://api.anthropic.com/v1/messages', 'https://api.openai.com/v1/chat/completions']);
});

test('a preferred setting of another company is ignored', function () {
    $company = companyWithTwoProviders();
    $foreign = AiProviderSetting::factory()->forProvider('gemini', 'gemini-2.0-flash')->create();
    Http::fake(['https://api.openai.com/*' => Http::response(openAiReply('from openai'))]);

    expect(app(AiService::class)->chat($company, '', [], [], 100, $foreign->id)->text)->toBe('from openai');
});

test('a stream switches provider only before the first chunk', function () {
    $company = companyWithTwoProviders();
    Http::fake([
        'https://api.openai.com/*' => Http::response('', 500),
        'https://api.anthropic.com/*' => Http::response(
            "event: content_block_delta\ndata: ".json_encode(['type' => 'content_block_delta', 'delta' => ['type' => 'text_delta', 'text' => 'Hi there']])."\n\n",
            200,
            ['Content-Type' => 'text/event-stream'],
        ),
    ]);

    $chunks = iterator_to_array(app(AiService::class)->stream($company, '', 'Hello'), false);

    expect(implode('', $chunks))->toBe('Hi there');
});

test('a stream that breaks after sending text is not retried on another provider', function () {
    $company = companyWithTwoProviders();
    $partial = 'data: '.json_encode(['choices' => [['delta' => ['content' => 'Partial']]]])."\n\n";
    Http::fake(['https://api.openai.com/*' => Http::response($partial, 200, ['Content-Type' => 'text/event-stream'])]);

    $chunks = iterator_to_array(app(AiService::class)->stream($company, '', 'Hello'), false);

    expect(implode('', $chunks))->toBe('Partial');
    Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'anthropic'));
});

test('the chat asks the model the recruiter picked first and keeps working when it fails', function () {
    $company = companyWithTwoProviders();
    $user = User::factory()->create(['company_id' => $company->id, 'role' => 'hr']);
    $claude = $company->aiProviderSettings()->where('provider', 'claude')->sole();
    $conversation = ChatConversation::factory()->create(['company_id' => $company->id, 'user_id' => $user->id]);
    $openAiStream = 'data: '.json_encode(['choices' => [['delta' => ['content' => 'ok']]]])."\n\ndata: [DONE]\n\n";

    Http::fake(function (Request $request) use ($openAiStream) {
        if (str_contains($request->url(), 'anthropic')) {
            return Http::response([], 500);
        }

        return str_contains($request->body(), '"stream":true')
            ? Http::response($openAiStream, 200, ['Content-Type' => 'text/event-stream'])
            : Http::response(openAiReply('Hello, ask me about candidates.'));
    });

    $stream = $this->actingAs($user)
        ->post(route('chat.messages.store', $conversation), ['message' => 'hi', 'ai_setting_id' => $claude->id])
        ->streamedContent();

    $openAi = $company->aiProviderSettings()->where('provider', 'openai')->sole();

    expect($stream)->toContain('event: done')->not->toContain('event: error')
        ->toContain('event: fallback')
        ->toContain('"setting_id":'.$openAi->id)
        ->toContain('failed, so OpenAI');
    expect(collect(Http::recorded())->first()[0]->url())->toContain('anthropic');
    // After the switch the failed provider is not asked again for this answer.
    expect(collect(Http::recorded())->filter(fn (array $pair): bool => str_contains($pair[0]->url(), 'anthropic')))->toHaveCount(1);
});

test('the chat sends no fallback event when the chosen model works', function () {
    $company = companyWithTwoProviders();
    $user = User::factory()->create(['company_id' => $company->id, 'role' => 'hr']);
    $conversation = ChatConversation::factory()->create(['company_id' => $company->id, 'user_id' => $user->id]);
    Http::fake(['https://api.openai.com/*' => Http::response(openAiReply('Hello, ask me about candidates.'))]);

    $stream = $this->actingAs($user)->post(route('chat.messages.store', $conversation), ['message' => 'hi'])->streamedContent();

    expect($stream)->toContain('event: done')->not->toContain('event: fallback');
});

test('the service reports which provider replaced the failed one', function () {
    $company = companyWithTwoProviders();
    $service = app(AiService::class);
    Http::fake([
        'https://api.openai.com/*' => Http::sequence()->push([], 500)->push(openAiReply('fine')),
        'https://api.anthropic.com/*' => Http::response(claudeReply('from claude')),
    ]);

    $service->complete($company, '', 'Hi');
    expect($service->lastFallback()['from']->provider)->toBe('openai')
        ->and($service->lastFallback()['to']->provider)->toBe('claude');

    $service->complete($company, '', 'Hi');
    expect($service->lastFallback())->toBeNull();
});

test('the chat rejects a model that belongs to another company', function () {
    $user = User::factory()->create(['role' => 'hr']);
    AiProviderSetting::factory()->for($user->company)->create();
    $foreign = AiProviderSetting::factory()->create();
    $conversation = ChatConversation::factory()->create(['company_id' => $user->company_id, 'user_id' => $user->id]);

    $this->actingAs($user)->postJson(route('chat.messages.store', $conversation), ['message' => 'hi', 'ai_setting_id' => $foreign->id])
        ->assertJsonValidationErrors('ai_setting_id');
});

test('the chat pages list the configured models to pick from', function () {
    $company = companyWithTwoProviders();
    $user = User::factory()->create(['company_id' => $company->id, 'role' => 'hr']);

    $this->actingAs($user)->get(route('chat.index'))->assertOk()
        ->assertSee('name="ai_setting_id"', false)->assertSee('OpenAI · gpt-4o-mini')->assertSee('claude-haiku-5-5');
});

test('the chat lists the server default Senopati AI first and uses it when selected', function () {
    config([
        'ai.default.provider' => 'senopati',
        'ai.default.model' => 'qwen3:14b',
        'ai.default.api_key' => 'server-senopati-secret',
    ]);

    $company = companyWithTwoProviders();
    $user = User::factory()->create(['company_id' => $company->id, 'role' => 'hr']);
    $conversation = ChatConversation::factory()->create(['company_id' => $company->id, 'user_id' => $user->id]);

    $this->actingAs($user)->get(route('chat.index'))->assertOk()
        ->assertSeeInOrder(['value="default"', 'Senopati ITS AI · qwen3:14b (Default)', 'OpenAI · gpt-4o-mini'], false);

    Http::fake([
        'https://senopati.lab-alpro.com/llm-gateway/v1/chat/completions' => Http::response([
            'choices' => [['message' => ['content' => 'Answered by Default Senopati']]],
        ]),
    ]);

    $stream = $this->actingAs($user)
        ->post(route('chat.messages.store', $conversation), ['message' => 'hi', 'ai_setting_id' => 'default'])
        ->streamedContent();

    expect($stream)->toContain('event: done')->not->toContain('event: error');
    expect($conversation->messages()->latest('id')->first()->content)->toBe('Answered by Default Senopati');
    Http::assertSent(fn (Request $request) => str_contains($request->url(), 'senopati') && $request->header('Authorization')[0] === 'Bearer server-senopati-secret');
});

test('a company that puts its own provider first never silently falls back to the server default', function () {
    config([
        'ai.default.provider' => 'senopati',
        'ai.default.model' => 'qwen3:14b',
        'ai.default.api_key' => 'server-senopati-secret',
    ]);

    $company = Company::factory()->create(['default_ai_position' => 1]);
    AiProviderSetting::factory()->for($company)->forProvider('openai', 'gpt-4o-mini')->create([
        'api_key' => 'openai-key',
        'position' => 0,
    ]);

    Http::fake([
        'https://api.openai.com/*' => Http::response([], 500),
        'https://senopati.lab-alpro.com/*' => Http::response([
            'choices' => [['message' => ['content' => 'Should not be called automatically']]],
        ]),
    ]);

    expect(fn () => app(AiService::class)->complete($company, '', 'Hi'))
        ->toThrow(AiProviderException::class);

    Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'senopati'));

    $user = User::factory()->create(['company_id' => $company->id, 'role' => 'hr']);
    $conversation = ChatConversation::factory()->create(['company_id' => $company->id, 'user_id' => $user->id]);

    $stream = $this->actingAs($user)
        ->post(route('chat.messages.store', $conversation), ['message' => 'hi', 'ai_setting_id' => 'default'])
        ->streamedContent();

    expect($stream)->toContain('event: done')->not->toContain('event: error');
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'senopati'));
});
