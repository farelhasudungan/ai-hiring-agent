@props(['value'])

@if ($value)
    <time datetime="{{ $value->copy()->utc()->toIso8601String() }}" data-local-time>{{ $value->format('d M Y H:i') }}</time>
@endif
