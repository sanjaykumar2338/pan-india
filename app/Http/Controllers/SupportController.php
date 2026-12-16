<?php

namespace App\Http\Controllers;

use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use Illuminate\Http\Request;

class SupportController extends Controller
{
    public function agentIndex(Request $request)
    {
        $query = SupportTicket::where('user_id', $request->user()->id);
        $this->applyFilters($request, $query);

        return view('agent.support', [
            'tickets' => $query->latest('updated_at')->paginate(15)->withQueryString(),
            'summary' => $this->summary($request->user()->id),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'subject' => 'required|string|max:160',
            'category' => 'required|in:shipment,payment,account,other',
            'message' => 'required|string|max:5000',
            'awb' => 'nullable|string|max:40',
        ]);
        $message = $data['message'];
        unset($data['message']);
        $ticket = SupportTicket::create($data + ['user_id' => $request->user()->id, 'message' => $message]);
        $this->addMessage($ticket, $request->user()->id, $message);

        return redirect()->route('agent.support.show', $ticket)->with('status', 'Support ticket submitted.');
    }

    public function adminIndex(Request $request)
    {
        $query = SupportTicket::with('user');
        $this->applyFilters($request, $query);

        return view('admin.support', [
            'tickets' => $query->latest('updated_at')->paginate(20)->withQueryString(),
            'summary' => $this->summary(),
        ]);
    }

    public function adminShow(SupportTicket $ticket)
    {
        return view('admin.support-show', ['ticket' => $ticket->load(['user', 'repliedBy', 'messages.user'])]);
    }

    public function agentShow(Request $request, SupportTicket $ticket)
    {
        abort_unless($ticket->user_id === $request->user()->id, 403);

        return view('agent.support-show', ['ticket' => $ticket->load(['messages.user'])]);
    }

    public function reply(Request $request, SupportTicket $ticket)
    {
        abort_unless($request->user()->isAdmin() || $ticket->user_id === $request->user()->id, 403);
        $data = $request->validate(['message' => 'required|string|max:5000']);
        $this->addMessage($ticket, $request->user()->id, $data['message']);

        if ($request->user()->isAdmin()) {
            $ticket->update(['admin_reply' => $data['message'], 'replied_by' => $request->user()->id]);
        } else {
            $ticket->touch();
        }

        return back()->with('status', 'Reply sent.');
    }

    public function update(Request $request, SupportTicket $ticket)
    {
        $data = $request->validate([
            'status' => 'required|in:open,in_progress,resolved',
            'admin_reply' => 'nullable|string|max:5000',
        ]);
        $ticket->update(['status' => $data['status']]);

        if (! empty($data['admin_reply'])) {
            $this->addMessage($ticket, $request->user()->id, $data['admin_reply']);
            $ticket->update(['admin_reply' => $data['admin_reply'], 'replied_by' => $request->user()->id]);
        }

        return back()->with('status', 'Support ticket status updated.');
    }

    private function addMessage(SupportTicket $ticket, int $userId, string $body): void
    {
        SupportTicketMessage::create(['support_ticket_id' => $ticket->id, 'user_id' => $userId, 'body' => $body]);
        $ticket->touch();
    }

    private function applyFilters(Request $request, $query): void
    {
        $query->when($request->filled('search'), function ($query) use ($request): void {
            $search = trim((string) $request->input('search'));
            $query->where(function ($query) use ($search): void {
                $query->where('subject', 'like', '%'.$search.'%')
                    ->orWhere('awb', 'like', '%'.$search.'%')
                    ->orWhere('id', is_numeric($search) ? (int) $search : -1);
            });
        });
        $query->when($request->filled('category'), fn ($query) => $query->where('category', $request->input('category')));
        $query->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')));
    }

    private function summary(?int $userId = null): array
    {
        $query = SupportTicket::query()->when($userId, fn ($query) => $query->where('user_id', $userId));

        return [
            'total' => (clone $query)->count(),
            'open' => (clone $query)->where('status', 'open')->count(),
            'in_progress' => (clone $query)->where('status', 'in_progress')->count(),
            'resolved' => (clone $query)->where('status', 'resolved')->count(),
        ];
    }
}
