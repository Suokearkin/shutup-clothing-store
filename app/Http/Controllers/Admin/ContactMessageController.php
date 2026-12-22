<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\ReadsListFilters;
use App\Http\Controllers\Controller;
use App\Models\ContactMessage;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ContactMessageController extends Controller
{
    use ReadsListFilters;

    public function index(Request $request): View
    {
        $state = $this->choice($request, 'state', ['unread', 'read']);
        $q = $this->searchTerm($request);

        $messages = ContactMessage::withReadState($state)
            ->search($q)
            ->orderBy('created_at', 'desc')
            ->orderBy('id', 'desc')
            ->paginate(20)
            ->withQueryString();

        return view('admin.contact-messages.index', compact('messages', 'state', 'q'));
    }

    public function show(ContactMessage $contactMessage): View
    {
        if ($contactMessage->read_at === null) {
            $contactMessage->update(['read_at' => now()]);
        }

        return view('admin.contact-messages.show', ['message' => $contactMessage]);
    }
}
