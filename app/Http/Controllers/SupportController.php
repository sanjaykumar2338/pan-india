<?php

namespace App\Http\Controllers;

use App\Models\SupportTicket;
use Illuminate\Http\Request;

class SupportController extends Controller
{
    public function agentIndex(Request $request)
    {
        return view('agent.support', ['tickets' => SupportTicket::where('user_id', $request->user()->id)->latest()->paginate(15)]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['subject' => 'required|string|max:160', 'category' => 'required|in:shipment,payment,account,other', 'message' => 'required|string|max:5000', 'awb' => 'nullable|string|max:40']);
        SupportTicket::create($data + ['user_id' => $request->user()->id]);

        return back()->with('status', 'Support ticket submitted.');
    }

    public function adminIndex()
    {
        return view('admin.support', ['tickets' => SupportTicket::with(['user', 'repliedBy'])->latest()->paginate(20)]);
    }

    public function update(Request $request, SupportTicket $ticket)
    {
        $data = $request->validate(['status' => 'required|in:open,in_progress,resolved', 'admin_reply' => 'nullable|string|max:5000']);
        $data['replied_by'] = ! empty($data['admin_reply']) ? $request->user()->id : $ticket->replied_by;
        $ticket->update($data);

        return back()->with('status', 'Support ticket updated.');
    }
}
