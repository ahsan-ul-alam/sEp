@props(['action', 'method' => 'POST', 'confirm' => null, 'danger' => false, 'reload' => false, 'reset' => true, 'files' => false])
<form action="{{ $action }}" method="POST" @if ($files) enctype="multipart/form-data" @endif
    x-data="ajaxForm({ reload: @js($reload), reset: @js($reset) })"
    x-on:submit.prevent="submit($event)"
    @if ($confirm) data-confirm="{{ $confirm }}" data-danger="{{ $danger ? 'true' : 'false' }}" @endif
    {{ $attributes }}>
    @csrf
    @if (strtoupper($method) !== 'POST')
        @method($method)
    @endif
    {{ $slot }}
</form>
