<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\TicketNotifications;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class NotificationController extends Controller
{
    public function __construct(private TicketNotifications $notifications) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'items' => $request->user()->notifications()->paginate(20),
            'unread' => $request->user()->unreadNotifications()->count(),
        ]);
    }

    public function read(Request $request, string $notification): Response
    {
        $request->user()->notifications()->findOrFail($notification)->markAsRead();
        $this->notifications->inboxChanged($request->user()->id);

        return response()->noContent();
    }

    public function readAll(Request $request): Response
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);
        $this->notifications->inboxChanged($request->user()->id);

        return response()->noContent();
    }

    public function destroy(Request $request, string $notification): Response
    {
        $request->user()->notifications()->findOrFail($notification)->delete();
        $this->notifications->inboxChanged($request->user()->id);

        return response()->noContent();
    }
}
