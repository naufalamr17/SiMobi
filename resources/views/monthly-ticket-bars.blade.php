@php($monthlyPeak = max(1, $totals->max($mode)))
<div>
    <span>{{ $label }}</span>
    <b>{{ $amount($totals->sum($mode)) }}</b>
    <div class="mini-bars" role="img" aria-label="Monthly {{ Str::plural($unit) }}, January to December">
        @foreach($months as $date => $month)
            <i title="{{ $monthName($date) }} · {{ $month[$mode] }} {{ Str::plural($unit, $month[$mode]) }}"
                style="height:{{ 100 * $month[$mode] / $monthlyPeak }}%"
                @class(['is-empty' => !$month[$mode], 'is-current' => $period === $date])></i>
        @endforeach
    </div>
</div>
