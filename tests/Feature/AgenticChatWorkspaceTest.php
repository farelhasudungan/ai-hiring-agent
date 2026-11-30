<?php

use App\Livewire\AgenticChatWorkspace;
use App\Models\ChatLog;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create();
});

function fakeOllamaStream(string $first = 'Chunk 1 ', string $second = 'Chunk 2'): void
{
    Http::fake([
        'http://localhost:11434/api/chat' => Http::response(
            "{\"model\":\"qwen3:14b\",\"message\":{\"content\":\"{$first}\"},\"done\":false}\n"
            ."{\"model\":\"qwen3:14b\",\"message\":{\"content\":\"{$second}\"},\"done\":true,\"prompt_eval_count\":10,\"eval_count\":15}\n",
            200,
            ['Content-Type' => 'application/x-ndjson']
        ),
    ]);
}

// ── Page access and ownership ───────────────────────────────────────────────

test('guests are redirected from the chat workspace', function () {
    $this->get(route('agentic-chat.workspace'))
        ->assertRedirect(route('filament.admin.auth.login'));
});

test('the workspace lists only the authenticated user sessions', function () {
    ChatSession::factory()->create(['user_id' => $this->user->id, 'title' => 'Sesi milik saya']);
    ChatSession::factory()->create(['title' => 'Sesi pengguna lain']);

    $this->actingAs($this->user)
        ->get(route('agentic-chat.workspace'))
        ->assertOk()
        ->assertSee('Sesi milik saya')
        ->assertDontSee('Sesi pengguna lain')
        ->assertSee(route('agentic-chat.stream'), false)
        ->assertSee('data-update-uri', false)
        ->assertSee('wire:id', false)
        ->assertSee('data-chat-form', false)
        ->assertSee('data-chat-input', false)
        ->assertSee('data-chat-stream-text', false);
});

test('a foreign session in the url is not accessible', function () {
    $foreign = ChatSession::factory()->create();

    $this->actingAs($this->user)
        ->get(route('agentic-chat.workspace', ['session' => $foreign->id]))
        ->assertNotFound();
});

test('the workspace renders persisted messages in order', function () {
    $session = ChatSession::factory()->create(['user_id' => $this->user->id]);
    ChatMessage::factory()->create(['chat_session_id' => $session->id, 'role' => 'user', 'content' => 'Pertanyaan pertama']);
    ChatMessage::factory()->create(['chat_session_id' => $session->id, 'role' => 'assistant', 'content' => 'Jawaban pertama']);

    $this->actingAs($this->user)
        ->get(route('agentic-chat.workspace', ['session' => $session->id]))
        ->assertOk()
        ->assertSeeInOrder(['Pertanyaan pertama', 'Jawaban pertama']);
});

test('the workspace shows provider and token metadata from the latest chat log', function () {
    $session = ChatSession::factory()->create(['user_id' => $this->user->id]);
    ChatLog::factory()->senopati()->create([
        'chat_session_id' => $session->id,
        'user_id' => $this->user->id,
        'model_used' => 'qwen3:14b',
        'prompt_tokens' => 12,
        'completion_tokens' => 34,
        'total_tokens' => 46,
    ]);

    $this->actingAs($this->user)
        ->get(route('agentic-chat.workspace', ['session' => $session->id]))
        ->assertOk()
        ->assertSee('senopati')
        ->assertSee('qwen3:14b')
        ->assertSee('46');
});

test('the workspace shows the empty state for a new conversation', function () {
    $this->actingAs($this->user)
        ->get(route('agentic-chat.workspace'))
        ->assertOk()
        ->assertSee('Mulai obrolan baru');
});

test('the legacy session list redirects to the workspace', function () {
    $this->actingAs($this->user)
        ->get(route('agentic-chat.sessions.index'))
        ->assertRedirect(route('agentic-chat.workspace'));
});

// ── Livewire state ─────────────────────────────────────────────────────────

test('selecting a session loads its messages', function () {
    $session = ChatSession::factory()->create(['user_id' => $this->user->id]);
    ChatMessage::factory()->create([
        'chat_session_id' => $session->id,
        'role' => 'user',
        'content' => 'Isi sesi terpilih',
    ]);

    $this->actingAs($this->user);

    Livewire::test(AgenticChatWorkspace::class)
        ->call('selectSession', $session->id)
        ->assertSet('sessionId', $session->id)
        ->assertSee('Isi sesi terpilih');
});

test('selecting another user session is rejected', function () {
    $foreign = ChatSession::factory()->create();

    $this->actingAs($this->user);

    Livewire::test(AgenticChatWorkspace::class)
        ->call('selectSession', $foreign->id)
        ->assertNotFound();
});

test('starting a new chat clears the selected session', function () {
    $session = ChatSession::factory()->create(['user_id' => $this->user->id]);

    $this->actingAs($this->user);

    Livewire::test(AgenticChatWorkspace::class)
        ->call('selectSession', $session->id)
        ->call('newChat')
        ->assertSet('sessionId', null);
});

test('a completed conversation event selects the persisted session', function () {
    $session = ChatSession::factory()->create(['user_id' => $this->user->id]);

    $this->actingAs($this->user);

    Livewire::test(AgenticChatWorkspace::class)
        ->set('prompt', 'Pertanyaan')
        ->call('sendPrompt')
        ->dispatch('conversation-completed', sessionId: $session->id)
        ->assertSet('sessionId', $session->id)
        ->assertSet('isProcessing', false);
});

// ── Browser streaming transport ────────────────────────────────────────────

test('the browser stream endpoint streams chunks and persists the exchange', function () {
    fakeOllamaStream();

    $response = $this->actingAs($this->user)->post(
        route('agentic-chat.stream'),
        ['prompt' => 'Jelaskan middleware!'],
        ['Accept' => 'text/event-stream']
    );

    $response->assertOk();
    expect($response->headers->get('Content-Type'))->toContain('text/event-stream');

    $content = $response->streamedContent();

    expect($content)->toContain('data: {"chunk":"Chunk 1 "}')
        ->and($content)->toContain('data: {"chunk":"Chunk 2"}')
        ->and($content)->toContain('"status":"[DONE]"')
        ->and($content)->toContain('data: [DONE]');

    $this->assertDatabaseHas('chat_sessions', ['user_id' => $this->user->id]);
    $this->assertDatabaseHas('chat_messages', ['role' => 'user', 'content' => 'Jelaskan middleware!']);
    $this->assertDatabaseHas('chat_messages', ['role' => 'assistant', 'content' => 'Chunk 1 Chunk 2']);
    $this->assertDatabaseHas('chat_logs', [
        'user_id' => $this->user->id,
        'provider' => 'ollama',
        'model_used' => 'qwen3:14b',
        'prompt_tokens' => 10,
        'completion_tokens' => 15,
        'total_tokens' => 25,
    ]);
});

test('the browser stream endpoint resumes a session without duplicating records', function () {
    $session = ChatSession::factory()->create(['user_id' => $this->user->id]);
    fakeOllamaStream();

    $first = $this->actingAs($this->user)->post(
        route('agentic-chat.stream'),
        ['prompt' => 'Pertanyaan lanjutan', 'session_id' => $session->id],
        ['Accept' => 'text/event-stream']
    );
    $first->assertOk();
    $first->streamedContent();

    $second = $this->actingAs($this->user)->post(
        route('agentic-chat.stream'),
        ['prompt' => 'Pertanyaan kedua', 'session_id' => $session->id],
        ['Accept' => 'text/event-stream']
    );
    $second->assertOk();
    $second->streamedContent();

    expect($session->messages()->count())->toBe(4)
        ->and($session->chatLogs()->count())->toBe(2)
        ->and(ChatSession::query()->count())->toBe(1);
});

test('the browser stream endpoint rejects a foreign session id', function () {
    $foreign = ChatSession::factory()->create();
    Http::fake();

    $this->actingAs($this->user)
        ->post(
            route('agentic-chat.stream'),
            ['prompt' => 'Halo', 'session_id' => $foreign->id],
            ['Accept' => 'text/event-stream']
        )
        ->assertStatus(422)
        ->assertJsonValidationErrors(['session_id']);

    expect(ChatLog::query()->count())->toBe(0);
});

test('the browser stream endpoint returns a safe error and persists nothing when providers fail', function () {
    Http::fake([
        'http://localhost:11434/api/chat' => Http::response('Service Unavailable', 503),
        'https://senopati.its.ac.id/llm-gateway/v1/chat/completions' => Http::response('Service Unavailable', 503),
    ]);

    $response = $this->actingAs($this->user)->post(
        route('agentic-chat.stream'),
        ['prompt' => 'Permintaan yang gagal'],
        ['Accept' => 'text/event-stream']
    );

    $response->assertOk();
    $content = $response->streamedContent();

    expect($content)->toContain('event: error')
        ->and($content)->not->toContain('Service Unavailable')
        ->and($content)->not->toContain('localhost:11434');

    expect(ChatLog::query()->count())->toBe(0)
        ->and(ChatMessage::query()->count())->toBe(0);
});

test('guests cannot use the browser stream endpoint', function () {
    $this->post(route('agentic-chat.stream'), ['prompt' => 'Halo'])
        ->assertRedirect(route('filament.admin.auth.login'));
});

// ── Reactive prompt and loading state ──────────────────────────────────────

test('a valid prompt is handed to the streaming transport and clears the composer', function () {
    $this->actingAs($this->user);

    Livewire::test(AgenticChatWorkspace::class)
        ->set('prompt', 'Susun 3 pertanyaan wawancara backend.')
        ->call('sendPrompt')
        ->assertHasNoErrors()
        ->assertSet('prompt', '')
        ->assertSet('lastPrompt', 'Susun 3 pertanyaan wawancara backend.')
        ->assertSet('isProcessing', true)
        ->assertDispatched('stream-requested', prompt: 'Susun 3 pertanyaan wawancara backend.');
});

test('the prompt is trimmed before it is submitted', function () {
    $this->actingAs($this->user);

    Livewire::test(AgenticChatWorkspace::class)
        ->set('prompt', '   Halo Roku   ')
        ->call('sendPrompt')
        ->assertSet('lastPrompt', 'Halo Roku');
});

test('an empty prompt is rejected and keeps the composer idle', function () {
    $this->actingAs($this->user);

    Livewire::test(AgenticChatWorkspace::class)
        ->set('prompt', '    ')
        ->call('sendPrompt')
        ->assertHasErrors(['prompt' => 'required'])
        ->assertSet('isProcessing', false)
        ->assertNotDispatched('stream-requested');
});

test('a prompt longer than 1000 characters is rejected', function () {
    $this->actingAs($this->user);

    Livewire::test(AgenticChatWorkspace::class)
        ->set('prompt', str_repeat('a', 1001))
        ->call('sendPrompt')
        ->assertHasErrors(['prompt' => 'max'])
        ->assertNotDispatched('stream-requested');
});

test('a second submission is ignored while the first one is still processing', function () {
    $this->actingAs($this->user);

    $component = Livewire::test(AgenticChatWorkspace::class)
        ->set('prompt', 'Pertanyaan pertama')
        ->call('sendPrompt')
        ->assertDispatched('stream-requested', prompt: 'Pertanyaan pertama');

    $component
        ->set('prompt', 'Pertanyaan kedua')
        ->call('sendPrompt')
        ->assertNotDispatched('stream-requested')
        ->assertSet('isProcessing', true)
        ->assertSet('lastPrompt', 'Pertanyaan pertama');
});

test('the processing state is released after a persisted answer', function () {
    $session = ChatSession::factory()->create(['user_id' => $this->user->id]);

    $this->actingAs($this->user);

    Livewire::test(AgenticChatWorkspace::class)
        ->set('prompt', 'Pertanyaan')
        ->call('sendPrompt')
        ->call('conversationCompleted', $session->id)
        ->assertSet('isProcessing', false)
        ->assertSet('sessionId', $session->id)
        ->assertDispatched('chat-sessions-refreshed');
});

test('the processing state is released after a failure and offers a retry', function () {
    $this->actingAs($this->user);

    $component = Livewire::test(AgenticChatWorkspace::class)
        ->set('prompt', 'Pertanyaan')
        ->call('sendPrompt')
        ->call('conversationFailed', 'Layanan LLM tidak dapat dihubungi.')
        ->assertSet('isProcessing', false)
        ->assertSet('errorMessage', 'Layanan LLM tidak dapat dihubungi.')
        ->assertSee('Ulangi');

    $component->call('retryPrompt')
        ->assertDispatched('stream-requested', prompt: 'Pertanyaan')
        ->assertSet('isProcessing', true)
        ->assertSet('errorMessage', null);
});

test('the composer exposes genuine Livewire loading behaviour', function () {
    $this->actingAs($this->user)
        ->get(route('agentic-chat.workspace'))
        ->assertOk()
        ->assertSee('wire:submit="sendPrompt"', false)
        ->assertSee('wire:model="prompt"', false)
        ->assertSee('wire:loading.attr="disabled"', false)
        ->assertSee('wire:target="sendPrompt"', false)
        ->assertSee('data-chat-counter', false)
        ->assertSee('maxlength="1000"', false);
});

// ── Challenge 2: code visualizer ───────────────────────────────────────────

test('assistant code blocks are rendered in the code visualizer', function () {
    $session = ChatSession::factory()->create(['user_id' => $this->user->id]);
    ChatMessage::factory()->assistant()->create([
        'chat_session_id' => $session->id,
        'content' => "Berikut contohnya:\n\n```php\nclass CandidateController\n{\n    public function index()\n    {\n        return Candidate::query()->get();\n    }\n}\n```\n",
    ]);

    $this->actingAs($this->user);

    Livewire::test(AgenticChatWorkspace::class)
        ->call('selectSession', $session->id)
        ->assertSee('Berikut contohnya:')
        ->assertSee('data-code-block', false)
        ->assertSee('language-php', false)
        ->assertSee('class CandidateController', false)
        ->assertSee('data-code-copy', false);
});

test('every code block in a response gets its own visualizer card', function () {
    $session = ChatSession::factory()->create(['user_id' => $this->user->id]);
    ChatMessage::factory()->assistant()->create([
        'chat_session_id' => $session->id,
        'content' => "```javascript\nconst a = 1;\n```\n\n```sql\nselect 1;\n```",
    ]);

    $this->actingAs($this->user);
    $html = Livewire::test(AgenticChatWorkspace::class)->call('selectSession', $session->id)->html();

    expect(substr_count($html, 'data-code-block'))->toBe(2)
        ->and($html)->toContain('language-javascript')
        ->and($html)->toContain('language-sql');
});

test('the code visualizer shows an empty state when a conversation has no code', function () {
    $session = ChatSession::factory()->create(['user_id' => $this->user->id]);
    ChatMessage::factory()->assistant()->create([
        'chat_session_id' => $session->id,
        'content' => 'Kandidat ini cocok untuk tahap wawancara teknis.',
    ]);

    $this->actingAs($this->user);

    Livewire::test(AgenticChatWorkspace::class)
        ->call('selectSession', $session->id)
        ->assertSee('Belum ada blok kode pada obrolan ini.');
});

test('model output is escaped and never injected as executable markup', function () {
    $session = ChatSession::factory()->create(['user_id' => $this->user->id]);
    ChatMessage::factory()->assistant()->create([
        'chat_session_id' => $session->id,
        'content' => "<img src=x onerror=alert(1)>\n\n```html\n<script>alert(1)</script>\n```",
    ]);

    $this->actingAs($this->user);
    $html = Livewire::test(AgenticChatWorkspace::class)->call('selectSession', $session->id)->html();

    expect($html)->not->toContain('<img src=x onerror=alert(1)>')
        ->and($html)->not->toContain('<script>alert(1)</script>')
        ->and($html)->toContain('&lt;img src=x onerror=alert(1)&gt;')
        ->and($html)->toContain('&lt;script&gt;alert(1)&lt;/script&gt;');
});

// ── Processing-state transitions ────────────────────────────────────────────

/**
 * Whether the rendered submit button carries the real disabled attribute.
 * The CSS classes (`disabled:cursor-not-allowed`) must not count.
 */
function sendButtonIsDisabled(string $html): bool
{
    preg_match('/<button[^>]*data-chat-send[^>]*>/s', $html, $matches);

    return (bool) preg_match('/\sdisabled(?=[\s>])/', $matches[0] ?? '');
}

test('the composer is disabled while a request is in flight', function () {
    $this->actingAs($this->user);

    $component = Livewire::test(AgenticChatWorkspace::class)
        ->set('prompt', 'Pertanyaan')
        ->call('sendPrompt');

    expect(sendButtonIsDisabled($component->html()))->toBeTrue();
});

test('cancelling processing releases the composer and tells the browser to abort', function () {
    $this->actingAs($this->user);

    $component = Livewire::test(AgenticChatWorkspace::class)
        ->set('prompt', 'Pertanyaan')
        ->call('sendPrompt')
        ->call('cancelProcessing')
        ->assertSet('isProcessing', false)
        ->assertSet('errorMessage', null)
        ->assertDispatched('stream-cancelled');

    expect(sendButtonIsDisabled($component->html()))->toBeFalse();
});

test('switching conversation while streaming resets the processing state', function () {
    $session = ChatSession::factory()->create(['user_id' => $this->user->id]);

    $this->actingAs($this->user);

    Livewire::test(AgenticChatWorkspace::class)
        ->set('prompt', 'Pertanyaan')
        ->call('sendPrompt')
        ->assertSet('isProcessing', true)
        ->call('selectSession', $session->id)
        ->assertSet('isProcessing', false)
        ->assertSet('errorMessage', null)
        ->assertSet('sessionId', $session->id)
        ->assertDispatched('chat-session-activated', sessionId: $session->id);
});

test('starting a new conversation while streaming resets the processing state', function () {
    $this->actingAs($this->user);

    Livewire::test(AgenticChatWorkspace::class)
        ->set('prompt', 'Pertanyaan')
        ->call('sendPrompt')
        ->call('newChat')
        ->assertSet('isProcessing', false)
        ->assertSet('sessionId', null)
        ->assertDispatched('chat-session-activated');
});

test('a late completion after cancellation does not switch the conversation back', function () {
    $abandoned = ChatSession::factory()->create(['user_id' => $this->user->id]);
    $current = ChatSession::factory()->create(['user_id' => $this->user->id]);

    $this->actingAs($this->user);

    Livewire::test(AgenticChatWorkspace::class)
        ->call('selectSession', $abandoned->id)
        ->set('prompt', 'Pertanyaan')
        ->call('sendPrompt')
        ->call('cancelProcessing')
        ->call('selectSession', $current->id)
        ->dispatch('conversation-completed', sessionId: $abandoned->id)
        ->assertSet('sessionId', $current->id)
        ->assertSet('isProcessing', false);
});

test('a late failure after cancellation does not surface a stale error', function () {
    $this->actingAs($this->user);

    Livewire::test(AgenticChatWorkspace::class)
        ->set('prompt', 'Pertanyaan')
        ->call('sendPrompt')
        ->call('cancelProcessing')
        ->dispatch('conversation-failed', message: 'Koneksi terputus.')
        ->assertSet('errorMessage', null)
        ->assertSet('isProcessing', false);
});

test('a persisted conversation syncs the sidebar and the selected session', function () {
    $session = ChatSession::factory()->create(['user_id' => $this->user->id]);

    $this->actingAs($this->user);

    Livewire::test(AgenticChatWorkspace::class)
        ->set('prompt', 'Pertanyaan')
        ->call('sendPrompt')
        ->call('conversationCompleted', $session->id)
        ->assertSet('isProcessing', false)
        ->assertSet('sessionId', $session->id)
        ->assertDispatched('chat-sessions-refreshed')
        ->assertDispatched('chat-session-activated', sessionId: $session->id);
});

test('the composer is released after every terminal failure path', function () {
    $this->actingAs($this->user);

    $component = Livewire::test(AgenticChatWorkspace::class)
        ->set('prompt', 'Pertanyaan')
        ->call('sendPrompt')
        ->dispatch('conversation-failed', message: 'Layanan LLM tidak dapat dihubungi.')
        ->assertSet('isProcessing', false);

    expect(sendButtonIsDisabled($component->html()))->toBeFalse();

    // Retrying re-enters the same lifecycle and can fail again without sticking.
    $component->call('retryPrompt')
        ->assertSet('isProcessing', true)
        ->dispatch('conversation-failed', message: 'Layanan LLM tidak dapat dihubungi.')
        ->assertSet('isProcessing', false)
        ->assertSet('errorMessage', 'Layanan LLM tidak dapat dihubungi.');
});

test('the cancel action is only offered while processing', function () {
    $this->actingAs($this->user);

    $component = Livewire::test(AgenticChatWorkspace::class)
        ->set('prompt', 'Pertanyaan')
        ->call('sendPrompt');

    expect($component->html())->toContain('data-chat-cancel');

    $component->call('cancelProcessing');

    expect($component->html())->not->toContain('data-chat-cancel');
});

<<<<<<< HEAD
test('chat bubbles render user text plainly and assistant responses as safe markdown without empty text blocks', function () {
=======
test('chat bubbles wrap message text directly with pre-line without empty text blocks', function () {
>>>>>>> 909817468844d1b770976988193e86bfd55fe033
    $session = ChatSession::factory()->create(['user_id' => $this->user->id]);
    ChatMessage::factory()->create([
        'chat_session_id' => $session->id,
        'role' => 'user',
        'content' => "\nPertanyaan kandidat\n",
    ]);
    ChatMessage::factory()->assistant()->create([
        'chat_session_id' => $session->id,
<<<<<<< HEAD
        'content' => "\n### Penjelasan:\n1. **`using System;`**\nMengimpor namespace `System`.\n",
=======
        'content' => "\nJawaban asisten\n",
>>>>>>> 909817468844d1b770976988193e86bfd55fe033
    ]);
    ChatMessage::factory()->assistant()->create([
        'chat_session_id' => $session->id,
        'content' => "```php\necho 1;\n```",
    ]);

    $this->actingAs($this->user);

    $html = Livewire::test(AgenticChatWorkspace::class)
        ->call('selectSession', $session->id)
        ->html();

    expect($html)->toContain('<div class="whitespace-pre-line">Pertanyaan kandidat</div>')
<<<<<<< HEAD
        ->and($html)->toContain('<div class="chat-markdown"><h3>Penjelasan:</h3>')
        ->and($html)->toContain('<strong><code>using System;</code></strong><br>')
        ->and($html)->not->toContain('<div class="whitespace-pre-line"></div>')
        ->and($html)->not->toContain('<div class="chat-markdown"></div>');
});

test('assistant bubbles link extracted code blocks in place to matching code visualizer cards', function () {
    $session = ChatSession::factory()->create(['user_id' => $this->user->id]);
    $first = ChatMessage::factory()->assistant()->create([
        'chat_session_id' => $session->id,
        'content' => "Berikut contoh kode C#:\n\n```csharp\nConsole.WriteLine(\"Hello, World!\");\n```\n\n### Penjelasan:\nPenjelasan singkat.",
    ]);
    $second = ChatMessage::factory()->assistant()->create([
        'chat_session_id' => $session->id,
        'content' => "Query SQL:\n\n```sql\nselect 1;\n```",
    ]);

    $this->actingAs($this->user);

    $html = Livewire::test(AgenticChatWorkspace::class)
        ->call('selectSession', $session->id)
        ->html();

    expect($html)
        ->toContain('data-code-jump="code-'.$first->id.'-0-card"')
        ->toContain('id="code-'.$first->id.'-0-card"')
        ->toContain('Kode csharp di Code Visualizer')
        ->toContain('data-code-jump="code-'.$second->id.'-0-card"')
        ->toContain('id="code-'.$second->id.'-0-card"')
        ->toContain('Kode sql di Code Visualizer')
        ->toContain('language-csharp');
=======
        ->and($html)->toContain('<div class="whitespace-pre-line">Jawaban asisten</div>')
        ->and($html)->not->toContain('<div class="whitespace-pre-line"></div>');
>>>>>>> 909817468844d1b770976988193e86bfd55fe033
});
