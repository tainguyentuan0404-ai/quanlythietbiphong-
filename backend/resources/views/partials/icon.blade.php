@php
    $iconSize = $size ?? 16;
    $iconClass = trim('bi-icon ' . ($class ?? ''));
    $hasLabel = !empty($ariaLabel);
@endphp
<svg class="{{ $iconClass }}" width="{{ $iconSize }}" height="{{ $iconSize }}" fill="currentColor" viewBox="0 0 16 16" focusable="false"{!! $hasLabel ? ' role="img" aria-label="' . e($ariaLabel) . '"' : ' aria-hidden="true"' !!}>
    <use href="/icons/bootstrap-icons-sprite.svg#bi-{{ $name }}"></use>
</svg>
