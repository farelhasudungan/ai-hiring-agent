<?php

use App\Livewire\AgenticChatWorkspace;
use App\Livewire\ChatSessionSidebar;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create();
});

test('the sidebar lists only the authenticated user sessions', function () {
    ChatSession::factory()->create(['user_id' => $this->user->id, 'title' => 'Sesi milik saya']);
    ChatSession::factory()->create(['title' => 'Sesi pengguna lain']);

    $this->actingAs($this->user);

    Livewire::test(ChatSessionSidebar::class)
        ->assertSee('Sesi milik saya')
        ->assertDontSee('Sesi pengguna lain');
});

test('selecting a session dispatches the selection event', function () {
    $session = ChatSession::factory()->create(['user_id' => $this->user->id]);

    $this->actingAs($this->user);

    Livewire::test(ChatSessionSidebar::class)
        ->call('selectSession', $session->id)
        ->assertSet('activeSessionId', $session->id)
        ->assertDispatched('chat-session-selected', sessionId: $session->id);
});

test('selecting another user session is rejected by the sidebar', function () {
    $foreign = ChatSession::factory()->create();

    $this->actingAs($this->user);

    Livewire::test(ChatSessionSidebar::class)
        ->call('selectSession', $foreign->id)
        ->assertNotFound();
});

test('the new conversation button dispatches a new chat event', function () {
    $session = ChatSession::factory()->create(['user_id' => $this->user->id]);

    $this->actingAs($this->user);

    Livewire::test(ChatSessionSidebar::class)
        ->call('selectSession', $session->id)
        ->call('newChat')
        ->assertSet('activeSessionId', null)
        ->assertDispatched('chat-new-requested');
});

test('the workspace renders the sidebar component', function () {
    $this->actingAs($this->user);

    Livewire::test(AgenticChatWorkspace::class)
        ->assertSeeLivewire(ChatSessionSidebar::class);
});

test('a session selected event from the sidebar updates the workspace', function () {
    $session = ChatSession::factory()->create(['user_id' => $this->user->id]);
    ChatMessage::factory()->assistant()->create([
        'chat_session_id' => $session->id,
        'content' => 'Jawaban dari sesi terpilih',
    ]);

    $this->actingAs($this->user);

    Livewire::test(AgenticChatWorkspace::class)
        ->dispatch('chat-session-selected', sessionId: $session->id)
        ->assertSet('sessionId', $session->id)
        ->assertSee('Jawaban dari sesi terpilih');
});

test('a forged session id in the event payload cannot bypass ownership', function () {
    $foreign = ChatSession::factory()->create();

    $this->actingAs($this->user);

    Livewire::test(AgenticChatWorkspace::class)
        ->dispatch('chat-session-selected', sessionId: $foreign->id)
        ->assertNotFound();
});

test('a new chat event clears the workspace selection', function () {
    $session = ChatSession::factory()->create(['user_id' => $this->user->id]);

    $this->actingAs($this->user);

    Livewire::test(AgenticChatWorkspace::class)
        ->dispatch('chat-session-selected', sessionId: $session->id)
        ->dispatch('chat-new-requested')
        ->assertSet('sessionId', null);
});

// ── Active-session synchronisation ─────────────────────────────────────────

test('the sidebar highlights the active session', function () {
    $active = ChatSession::factory()->create(['user_id' => $this->user->id]);
    ChatSession::factory()->create(['user_id' => $this->user->id]);

    $this->actingAs($this->user);

    $component = Livewire::test(ChatSessionSidebar::class)
        ->set('activeSessionId', $active->id)
        ->assertSee('aria-current="true"', false);

    expect(substr_count($component->html(), 'aria-current="true"'))->toBe(1);
});

test('the workspace pushed activation event updates the sidebar highlight', function () {
    $session = ChatSession::factory()->create(['user_id' => $this->user->id]);

    $this->actingAs($this->user);

    Livewire::test(ChatSessionSidebar::class)
        ->dispatch('chat-session-activated', sessionId: $session->id)
        ->assertSet('activeSessionId', $session->id)
        ->assertSee('aria-current="true"', false)
        ->dispatch('chat-session-activated', sessionId: null)
        ->assertSet('activeSessionId', null)
        ->assertDontSee('aria-current="true"', false);
});

test('a freshly persisted session appears after the refresh event', function () {
    $this->actingAs($this->user);

    $component = Livewire::test(ChatSessionSidebar::class)
        ->assertDontSee('Sesi baru dari stream');

    ChatSession::factory()->create([
        'user_id' => $this->user->id,
        'title' => 'Sesi baru dari stream',
    ]);

    $component->dispatch('chat-sessions-refreshed')
        ->assertSee('Sesi baru dari stream');
});

test('the sidebar keeps the active session after a refresh', function () {
    $session = ChatSession::factory()->create(['user_id' => $this->user->id]);

    $this->actingAs($this->user);

    Livewire::test(ChatSessionSidebar::class)
        ->dispatch('chat-session-activated', sessionId: $session->id)
        ->dispatch('chat-sessions-refreshed')
        ->assertSet('activeSessionId', $session->id)
        ->assertSee('aria-current="true"', false);
});
