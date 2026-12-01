<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Read-only audit trail. There are intentionally no edit or delete routes.
 */
class AuditLogController extends Controller
{
    public function index(Request $request): View|string
    {
        $logs = AuditLog::query()
            ->with('user')
            ->when($request->filled('action'), fn ($q) => $q->where('action', 'like', '%'.$request->string('action').'%'))
            ->when($request->filled('user'), fn ($q) => $q->where('user_id', $request->integer('user')))
            ->when($request->filled('from'), fn ($q) => $q->where('created_at', '>=', $request->date('from')->startOfDay()))
            ->when($request->filled('to'), fn ($q) => $q->where('created_at', '<=', $request->date('to')->endOfDay()))
            ->latest('id')
            ->paginate(30)
            ->withQueryString();

        $view = view('admin.audit.index', [
            'logs' => $logs,
            'users' => User::query()->orderBy('name')->pluck('name', 'id'),
        ]);

        return $request->hasHeader('X-Partial') ? $view->fragment('table') : $view;
    }
}
