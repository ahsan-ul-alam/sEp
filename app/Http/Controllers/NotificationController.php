<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function index(Request $request): View
    {
        $notifications = $request->user()->notifications()
            ->when($request->query('filter') === 'unread', fn ($q) => $q->whereNull('read_at'))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('notifications.index', ['notifications' => $notifications]);
    }

    public function count(Request $request): JsonResponse
    {
        return response()->json(['count' => $request->user()->unreadNotifications()->count()]);
    }

    public function recent(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'unread' => $user->unreadNotifications()->count(),
            'notifications' => $user->notifications()->latest()->limit(10)->get()->map(fn (DatabaseNotification $n) => [
                'id' => $n->id,
                'title' => $n->data['title'] ?? '',
                'message' => $n->data['message'] ?? '',
                'url' => $n->data['url'] ?? null,
                'read' => $n->read_at !== null,
                'time' => $n->created_at->diffForHumans(),
                'read_url' => route('notifications.read', $n->id),
            ]),
        ]);
    }

    public function read(Request $request, string $notification): JsonResponse|RedirectResponse
    {
        $record = $request->user()->notifications()->whereKey($notification)->firstOrFail();
        $record->markAsRead();

        return $this->respond($request, __('Notification marked as read.'));
    }

    /**
     * Mark read or delete several of the user's own notifications.
     */
    public function bulk(Request $request): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['string', 'max:64'],
            'action' => ['required', 'in:mark_read,delete'],
        ]);

        $query = $request->user()->notifications()->whereIn('id', $data['ids']);
        $count = $data['action'] === 'delete' ? $query->delete() : $query->update(['read_at' => now()]);

        return $this->respond($request, __(':done processed, :skipped skipped.', ['done' => $count, 'skipped' => count($data['ids']) - $count]), null, ['done' => $count, 'skipped' => []]);
    }

    public function readAll(Request $request): JsonResponse|RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return $this->respond($request, __('All notifications marked as read.'));
    }
}
