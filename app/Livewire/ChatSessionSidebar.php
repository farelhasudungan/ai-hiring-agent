<?php

namespace App\Livewire;

use App\Models\ChatSession;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Conversation list for the Agentic Chat workspace.
 *
 * The sidebar owns no conversation state: it reports user intent with events and
 * the parent workspace validates ownership before loading anything.
 */
class ChatSessionSidebar extends Component
{
    public ?int $activeSessionId = null;

    /**
     * Emitted after a streamed answer is persisted so the list can refresh counts.
     */
    #[On('chat-sessions-refreshed')]
    public function refreshSessions(): void
    {
    }

    /**
     * Runtime sync with the workspace (new conversation, resumed session, reset).
     * The `active-session-id` prop only covers the first render.
     */
    #[On('chat-session-activated')]
    public function syncActiveSession(?int $sessionId = null): void
    {
        $this->activeSessionId = $sessionId;
    }

    public function selectSession(int $sessionId): void
    {
        $this->activeSessionId = $this->ownedSession($sessionId)->id;

        $this->dispatch('chat-session-selected', sessionId: $this->activeSessionId);
    }

    public function newChat(): void
    {
        $this->activeSessionId = null;

        $this->dispatch('chat-new-requested');
    }

    public function render(): View
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return view('livewire.chat-session-sidebar', [
            'sessions' => ChatSession::query()
                ->whereBelongsTo($user)
                ->withCount('messages')
                ->orderByDesc('updated_at')
                ->limit(50)
                ->get(),
        ]);
    }

    protected function ownedSession(int $sessionId): ChatSession
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return ChatSession::query()
            ->whereBelongsTo($user)
            ->findOrFail($sessionId);
    }
}
