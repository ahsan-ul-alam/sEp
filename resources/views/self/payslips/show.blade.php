<x-layouts.app :title="__('Payslip').' '.$payroll->payslip_number">
    <x-page-header :title="__('Payslip — :month', ['month' => $payroll->period->label()])" :subtitle="$payroll->payslip_number" :back="$backRoute">
        <button type="button" class="btn btn-secondary" onclick="window.print()"><x-icon name="printer" class="size-4" />{{ __('Print') }}</button>
        <a href="{{ $pdfRoute }}" class="btn btn-primary"><x-icon name="download" class="size-4" />{{ __('Download PDF') }}</a>
    </x-page-header>

    @include('payslips._body', ['payroll' => $payroll])
</x-layouts.app>
