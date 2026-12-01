<?php

namespace App\Http\Controllers;

use App\Models\Notice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class NoticeFeedController extends Controller
{
    public function index(Request $request): View
    {
        $notices = Notice::query()
            ->live()
            ->visibleTo($request->user()->employee)
            ->latest('publish_at')
            ->latest()
            ->paginate(10);

        return view('notices.feed', ['notices' => $notices]);
    }

    public function show(Request $request, Notice $notice): View
    {
        $this->authorizeNotice($request, $notice);

        return view('notices.show', ['notice' => $notice]);
    }

    public function attachment(Request $request, Notice $notice): StreamedResponse
    {
        $this->authorizeNotice($request, $notice);
        abort_unless($notice->attachment_path && Storage::disk('local')->exists($notice->attachment_path), 404);

        return Storage::disk('local')->download($notice->attachment_path, $notice->attachment_name);
    }

    private function authorizeNotice(Request $request, Notice $notice): void
    {
        $user = $request->user();

        if ($user->can('notices.manage')) {
            return;
        }

        $visible = Notice::query()->whereKey($notice->id)->live()->visibleTo($user->employee)->exists();

        abort_unless($visible, 404);
    }
}
