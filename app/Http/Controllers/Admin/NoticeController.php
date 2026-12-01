<?php

namespace App\Http\Controllers\Admin;

use App\Enums\NoticePriority;
use App\Enums\NoticeStatus;
use App\Enums\NoticeType;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Notice;
use App\Services\NoticeService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class NoticeController extends Controller
{
    public function __construct(private NoticeService $notices) {}

    public function index(): View
    {
        return view('admin.notices.index', [
            'notices' => Notice::query()->with('creator')->withCount(['departments', 'employees'])->latest()->paginate(20),
        ]);
    }

    public function create(): View
    {
        return view('admin.notices.form', $this->formData(new Notice(['status' => NoticeStatus::Draft, 'priority' => NoticePriority::Normal, 'type' => NoticeType::General, 'target_all' => true])));
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $notice = DB::transaction(function () use ($request): Notice {
            $notice = Notice::query()->create($this->validated($request) + ['created_by' => $request->user()->id]);
            $this->syncTargets($notice, $request);

            return $notice;
        });

        $this->storeAttachment($notice, $request);
        $count = $this->notices->notifyIfLive($notice);

        return $this->respond($request, $count ? __('Notice published; :n employees notified.', ['n' => $count]) : __('Notice saved.'), route('notices.index'));
    }

    public function edit(Notice $notice): View
    {
        return view('admin.notices.form', $this->formData($notice->load(['departments', 'employees'])));
    }

    public function update(Request $request, Notice $notice): JsonResponse|RedirectResponse
    {
        DB::transaction(function () use ($request, $notice): void {
            $notice->update($this->validated($request));
            $this->syncTargets($notice, $request);
        });

        $this->storeAttachment($notice, $request);
        $count = $this->notices->notifyIfLive($notice);

        return $this->respond($request, $count ? __('Notice published; :n employees notified.', ['n' => $count]) : __('Notice updated.'), route('notices.index'));
    }

    public function destroy(Request $request, Notice $notice): JsonResponse|RedirectResponse
    {
        if ($notice->attachment_path) {
            Storage::disk('local')->delete($notice->attachment_path);
        }

        $notice->delete();

        return $this->respond($request, __('Notice deleted.'), route('notices.index'));
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(Notice $notice): array
    {
        return [
            'notice' => $notice,
            'departments' => Department::query()->orderBy('name')->pluck('name', 'id'),
            'employees' => Employee::query()->employed()->orderBy('full_name')->get()->mapWithKeys(fn ($e) => [$e->id => $e->full_name.' ('.$e->employee_code.')']),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:20000'],
            'type' => ['required', Rule::enum(NoticeType::class)],
            'priority' => ['required', Rule::enum(NoticePriority::class)],
            'status' => ['required', Rule::in([NoticeStatus::Draft->value, NoticeStatus::Published->value])],
            'publish_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date', 'after:publish_at'],
            'departments' => ['nullable', 'array'],
            'departments.*' => ['integer', Rule::exists('departments', 'id')],
            'employees' => ['nullable', 'array'],
            'employees.*' => ['integer', Rule::exists('employees', 'id')],
            'attachment' => ['nullable', 'file', 'max:'.config('hr.uploads.max_kb'), 'mimes:'.config('hr.uploads.document_mimes')],
        ]);

        $timezone = (string) setting('company.timezone');

        return [
            'title' => $data['title'],
            'body' => $data['body'],
            'type' => $data['type'],
            'priority' => $data['priority'],
            'status' => $data['status'],
            'publish_at' => ! empty($data['publish_at']) ? CarbonImmutable::parse($data['publish_at'], $timezone)->utc() : ($data['status'] === 'published' ? now() : null),
            'expires_at' => ! empty($data['expires_at']) ? CarbonImmutable::parse($data['expires_at'], $timezone)->utc() : null,
            'target_all' => $request->boolean('target_all'),
        ];
    }

    private function syncTargets(Notice $notice, Request $request): void
    {
        $notice->departments()->sync($notice->target_all ? [] : $request->input('departments', []));
        $notice->employees()->sync($notice->target_all ? [] : $request->input('employees', []));
    }

    private function storeAttachment(Notice $notice, Request $request): void
    {
        if (! $request->hasFile('attachment')) {
            return;
        }

        if ($notice->attachment_path) {
            Storage::disk('local')->delete($notice->attachment_path);
        }

        $file = $request->file('attachment');
        $notice->update([
            'attachment_path' => $file->store('notices', 'local'),
            'attachment_name' => mb_substr($file->getClientOriginalName(), 0, 200),
        ]);
    }
}
