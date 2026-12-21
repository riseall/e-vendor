<div class="d-flex align-items-center flex-wrap">
    <span class="text-muted font-weight-bold font-size-sm mr-3">
        <i class="fas fa-layer-group text-muted mr-1"></i> Threshold Kategori:
    </span>
    <span class="vnd-status vnd-status--success mr-2 font-weight-bolder font-size-xs">
        <i class="fas fa-check-circle mr-1 text-success"></i> BAIK &ge;
        {{ number_format($settings->threshold_baik, 0) }}
    </span>
    <span class="vnd-status vnd-status--warning mr-2 font-weight-bolder font-size-xs">
        <i class="fas fa-minus-circle mr-1 text-warning"></i> CUKUP &ge;
        {{ number_format($settings->threshold_cukup, 0) }}
    </span>
    <span class="vnd-status vnd-status--danger font-weight-bolder font-size-xs">
        <i class="fas fa-exclamation-circle mr-1 text-danger"></i> KURANG &lt;
        {{ number_format($settings->threshold_cukup, 0) }}
    </span>
</div>
