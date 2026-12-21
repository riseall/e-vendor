@php
    $totalVendors = $vendors->count();
    $countEvaluated = $annualEvaluations->count();
    $countBaik = $annualEvaluations->where('category', 'BAIK')->count();
    $countAttention = $annualEvaluations
        ->filter(function ($item) {
            return $item->has_score_drop_alert || $item->has_consecutive_low_alert || $item->category == 'KURANG';
        })
        ->count();
@endphp

<div class="row mb-6">
    <x-dash-card :value="$totalVendors" label="Total Vendor Approved" icon="fas fa-building" type="primary" />
    <x-dash-card :value="$countEvaluated" label="Evaluasi Tahunan"
        icon="fas fa-chart-bar" type="info" />
    <x-dash-card :value="$countBaik" label="Kategori Baik" icon="fas fa-check-circle" type="success" />
    <x-dash-card :value="$countAttention" label="Perlu Perhatian / Warning" icon="fas fa-exclamation-triangle" type="danger" />
</div>
