<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\EmployeeDocument;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EmployeeDocumentController extends Controller
{
    public function __construct(private AuditLogService $audit) {}

    public function store(Request $request, Employee $employee): JsonResponse|RedirectResponse
    {
        Gate::authorize('manageDocuments', $employee);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:60'],
            'document' => ['required', 'file', 'max:'.config('hr.uploads.max_kb'), 'mimes:'.config('hr.uploads.document_mimes')],
        ]);

        $file = $request->file('document');

        $document = $employee->documents()->create([
            'title' => $data['title'],
            'category' => $data['category'] ?? null,
            'path' => $file->store('employees/'.$employee->id.'/documents', 'local'),
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 200),
            'mime_type' => (string) $file->getMimeType(),
            'size' => (int) $file->getSize(),
            'uploaded_by' => $request->user()->id,
        ]);

        $this->audit->log('employee_document.uploaded', $employee, null, ['document_id' => $document->id, 'title' => $document->title]);

        return $this->respond($request, __('Document uploaded.'));
    }

    public function download(Employee $employee, EmployeeDocument $document): StreamedResponse
    {
        Gate::authorize('viewDocuments', $employee);
        abort_unless($document->employee_id === $employee->id && Storage::disk('local')->exists($document->path), 404);

        return Storage::disk('local')->download($document->path, $document->original_name);
    }

    public function destroy(Request $request, Employee $employee, EmployeeDocument $document): JsonResponse|RedirectResponse
    {
        Gate::authorize('manageDocuments', $employee);
        abort_unless($document->employee_id === $employee->id, 404);

        Storage::disk('local')->delete($document->path);
        $this->audit->log('employee_document.deleted', $employee, ['document_id' => $document->id, 'title' => $document->title], null);
        $document->delete();

        return $this->respond($request, __('Document deleted.'));
    }
}
