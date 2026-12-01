<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $report->title }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #1e293b; }
        h1 { font-size: 14px; margin: 0 0 2px; }
        .muted { color: #64748b; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th { background: #f1f5f9; text-align: left; padding: 4px; font-size: 8px; text-transform: uppercase; }
        td { padding: 4px; border-bottom: 1px solid #e2e8f0; }
    </style>
</head>
<body>
    <h1>{{ setting('company.name') }} — {{ $report->title }}</h1>
    <div class="muted">{{ collect($filters)->map(fn ($v, $k) => \Illuminate\Support\Str::headline($k).': '.$v)->implode(' · ') }} · {{ __('Generated :d', ['d' => format_datetime(now())]) }}</div>
    <table>
        <thead><tr>@foreach ($report->columns as $column)<th>{{ $column }}</th>@endforeach</tr></thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>@foreach ($row as $cell)<td>{{ $cell }}</td>@endforeach</tr>
            @empty
                <tr><td colspan="{{ count($report->columns) }}" class="muted">{{ __('No data for the selected filters') }}</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
