@props([
    'value' => 0,
    'label' => '',
    'icon' => 'flaticon2-layers-1',
    'type' => 'primary',
    'color' => null,
    'col' => 'col-6 col-sm mb-3 mb-sm-0',
])

@php
    $statType = $type;
    if ($color && $type === 'primary') {
        $statType = match (true) {
            str_contains($color, 'success') => 'success',
            str_contains($color, 'warning') => 'warning',
            str_contains($color, 'danger') => 'danger',
            str_contains($color, 'info') => 'info',
            default => $statType,
        };
    }

    $iconClass = !str_contains($icon, 'text-') ? $icon . ' text-white' : $icon;
@endphp

<div class="{{ $col }}">
    <div class="vnd-stat vnd-stat--{{ $statType }}">
        <div class="vnd-stat-icon">
            <i class="{{ $iconClass }}"></i>
        </div>
        <div>
            <div class="vnd-stat-num">{{ $value }}</div>
            <div class="vnd-stat-lbl">{{ $label }}</div>
        </div>
    </div>
</div>
