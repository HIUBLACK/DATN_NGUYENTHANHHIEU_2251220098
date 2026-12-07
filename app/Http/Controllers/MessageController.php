<?php

namespace App\Http\Controllers;

use App\Http\Requests\SendMessageRequest;
use App\Models\Message;
use App\Services\MessageService;
use App\Support\DisplayDate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class MessageController extends Controller
{
    public function __construct(private MessageService $messages) {}

    public function recruiterInbox(Request $request)
    {
        $request->validate(['conversation' => ['nullable', 'integer', 'min:1']]);
        $data = $this->messages->inbox($request->user(), $request->integer('conversation') ?: null);

        return view('employer.messages', $data + [
            'page' => 'messages', 'section' => 'messages', 'title' => 'Tin nhắn', 'seed' => [],
            'realOverview' => true,
        ]);
    }

    public function start(Request $request, string $application)
    {
        $conversation = $this->messages->start($request->user(), $application);
        $inbox = $request->routeIs('candidate.*') ? 'candidate.messages' : 'recruiter.messages';

        return redirect()->route($inbox, ['conversation' => $conversation->id], 303);
    }

    public function history(Request $request, string $id)
    {
        $request->validate(['before_id' => ['required', 'integer', 'min:1']]);
        $conversation = $this->messages->find($request->user(), (int) $id);
        $data = $this->messages->history($conversation, $request->integer('before_id'));
        $data['messages'] = $data['messages']->map(fn (Message $message) => $this->present($message, $request));

        return response()->json($data);
    }

    public function updates(Request $request, string $id)
    {
        $request->validate(['after_id' => ['required', 'integer', 'min:0']]);
        $conversation = $this->messages->find($request->user(), (int) $id);
        $data = $this->messages->updates($conversation, $request->integer('after_id'));
        $data['messages'] = $data['messages']->map(fn (Message $message) => $this->present($message, $request));
        $data['can_send'] = Gate::forUser($request->user())->allows('send', $conversation);
        $data['unread_count'] = $this->messages->unreadCount($request->user());
        $data['conversation_unread_count'] = $this->messages->conversationUnreadCount($request->user(), $conversation);

        return response()->json($data);
    }

    public function send(SendMessageRequest $request, string $id)
    {
        $conversation = $this->messages->find($request->user(), (int) $id);
        $data = $request->validated();
        $message = $this->messages->send($request->user(), $conversation, $data['client_message_id'], $data['content']);

        return response()->json(['message' => $this->present($message, $request)], $message->wasRecentlyCreated ? 201 : 200);
    }

    public function markRead(Request $request, string $id)
    {
        $request->validate(['through_id' => ['required', 'integer', 'min:1']]);
        $conversation = $this->messages->find($request->user(), (int) $id);
        $this->messages->markRead($request->user(), $conversation, $request->integer('through_id'));

        return response()->json([
            'unread_count' => $this->messages->unreadCount($request->user()),
            'conversation_unread_count' => $this->messages->conversationUnreadCount($request->user(), $conversation),
        ]);
    }

    public function unread(Request $request)
    {
        return response()->json(['unread_count' => $this->messages->unreadCount($request->user())]);
    }

    private function present(Message $message, Request $request): array
    {
        return [
            'id' => (string) $message->id,
            'content' => $message->content,
            'mine' => (string) $message->sender_id === (string) $request->user()->id,
            'date' => DisplayDate::format($message->created_at),
            'unread' => $message->read_at === null,
        ];
    }
}
