<?php

namespace App\Services;

use App\Models\Payroll;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Renders payslips from the approved payroll snapshot (never from live employee/salary data).
 */
class PayslipService
{
    public function download(Payroll $payroll): Response
    {
        $payroll->loadMissing(['items', 'period', 'payments']);

        return Pdf::loadView('payslips.pdf', [
            'payroll' => $payroll,
            'logo' => $this->logoDataUri(),
        ])->setPaper('a4')->download($payroll->payslip_number.'.pdf');
    }

    public function logoDataUri(): ?string
    {
        $path = setting('company.logo_path');

        if (! $path || ! Storage::disk('public')->exists($path)) {
            return null;
        }

        $mime = Storage::disk('public')->mimeType($path) ?: 'image/png';

        return 'data:'.$mime.';base64,'.base64_encode(Storage::disk('public')->get($path));
    }
}
