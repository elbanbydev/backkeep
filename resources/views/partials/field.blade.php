@php
    $value = $values[$key] ?? null;
    $saved = array_key_exists($key, $overrides);
    $id = 'f-' . str_replace(['.', '_'], '-', $key);
@endphp
<div>
    <label for="{{ $id }}">
        {{ $label }}
        @if ($saved)
            <span class="badge muted">saved here</span>
        @endif
    </label>

    @if ($type === 'bool')
        <input type="hidden" name="{{ $key }}" value="0">
        <input type="checkbox" id="{{ $id }}" name="{{ $key }}" value="1" @checked((bool) $value)>
    @elseif ($type === 'int')
        <input type="number" id="{{ $id }}" name="{{ $key }}" value="{{ $value }}" min="0">
    @elseif ($type === 'list')
        <input type="text" id="{{ $id }}" name="{{ $key }}" value="{{ is_array($value) ? implode(', ', $value) : (string) $value }}">
    @else
        <input type="text" id="{{ $id }}" name="{{ $key }}" value="{{ is_scalar($value) ? (string) $value : '' }}">
    @endif

    @if (! empty($hint))
        <div class="hint">{{ $hint }}</div>
    @endif
    <div class="hint"><code>{{ $key }}</code></div>
</div>
