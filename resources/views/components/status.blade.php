@props(['value'])
@if ($value instanceof \BackedEnum)
    <span {{ $attributes->merge(['class' => 'badge badge-'.(method_exists($value, 'color') ? $value->color() : 'gray')]) }}>{{ $value->label() }}</span>
@elseif ($value)
    <span {{ $attributes->merge(['class' => 'badge badge-gray']) }}>{{ \Illuminate\Support\Str::headline((string) $value) }}</span>
@else
    <span class="muted">—</span>
@endif
