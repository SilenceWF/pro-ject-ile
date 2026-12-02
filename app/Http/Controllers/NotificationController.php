<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request)
    {
        return view('notifications', [
            'notifications' => $request->user()->notifications()->latest()->paginate(30),
        ]);
    }

    /** Open a notification: mark it read and go where it points. */
    public function open(Request $request, string $id)
    {
        $n = $request->user()->notifications()->findOrFail($id);
        $n->markAsRead();
        $url = (string) ($n->data['url'] ?? route('home'));

        return redirect()->to(str_starts_with($url, url('/')) ? $url : route('home'));
    }

    public function readAll(Request $request)
    {
        $request->user()->unreadNotifications->markAsRead();

        return back();
    }
}
