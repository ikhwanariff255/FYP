{{-- Random Forest sebagai semakan kedua kepada model pertumbuhan & analisis peraturan --}}
@php $ai = $a['ai_check']; @endphp
<div class="tg-card">
    <div class="tg-row" style="flex-wrap: wrap;">
        <div>
            <h2 class="tg-h2">AI check</h2>
            <p class="tg-sub">Random Forest model compared with the growth model and water-quality rules</p>
        </div>
        @if ($ai)
            <span class="tg-badge tone-bg {{ $ai['paused'] ? 't-warning' : 't-gray' }}">
                {{ $ai['paused'] ? 'Paused: last run ' . $ai['at']?->diffForHumans() : 'Last run ' . $ai['at']?->diffForHumans() }}
            </span>
        @endif
    </div>

    @if (! $ai)
        <p class="tg-tiny" style="margin-top: .75rem;">No AI analysis yet. It runs on every valid sensor reading.</p>
    @else
        <div class="tg-grid tg-grid-2" style="margin-top: .9rem;">
            <div class="tg-card {{ $ai['risk_agrees'] ? 't-success' : 't-warning' }}" style="box-shadow: none;">
                <div class="tg-row">
                    <span class="tg-label">Risk</span>
                    <span class="tg-badge tone-bg">{{ $ai['risk_agrees'] ? '✓ Agrees' : '! Disagrees' }}</span>
                </div>
                <div class="tg-tiny" style="margin-top: .5rem;">
                    AI: <strong>{{ $ai['risk_status'] }}</strong> · Water-quality rules: <strong>{{ $ai['rule_status'] }}</strong>
                </div>
            </div>
            <div class="tg-card {{ $ai['weight_agrees'] ? 't-success' : 't-warning' }}" style="box-shadow: none;">
                <div class="tg-row">
                    <span class="tg-label">Fish weight</span>
                    <span class="tg-badge tone-bg">{{ $ai['weight_agrees'] ? '✓ Agrees' : '! Disagrees' }}</span>
                </div>
                <div class="tg-tiny" style="margin-top: .5rem;">
                    AI: <strong>{{ $ai['ml_weight'] }} g</strong> · Growth model: <strong>{{ $ai['growth_weight'] }} g</strong>
                    ({{ $ai['weight_diff'] > 0 ? '+' : '' }}{{ $ai['weight_diff'] }}%)
                </div>
            </div>
        </div>
        <p class="tg-tiny" style="margin-top: .6rem;">
            The growth model is the main estimate because it uses the full temperature history since stocking.
            {{ $ai['paused'] ? 'The AI looks at one reading at a time and is skipped while a sensor reports faulty values.' : 'The AI looks at one reading at a time.' }}
        </p>
    @endif
</div>
