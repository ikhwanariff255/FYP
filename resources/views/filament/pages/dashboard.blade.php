<x-filament-panels::page>
@include('filament.pages.pond.partials.styles')

<div class="tg" wire:poll.30s>
    {{-- RINGKASAN --}}
    <div class="tg-grid tg-grid-4">
        <div class="tg-card">
            <div class="tg-label">Ponds</div>
            <div class="tg-big">{{ $counts['total'] }}</div>
        </div>
        <div class="tg-card t-success">
            <div class="tg-label">Live</div>
            <div class="tg-big tone-text">{{ $counts['online'] }}</div>
        </div>
        <div class="tg-card {{ $counts['offline'] ? 't-danger' : 't-success' }}">
            <div class="tg-label">Offline / no data</div>
            <div class="tg-big tone-text">{{ $counts['offline'] }}</div>
        </div>
        <div class="tg-card {{ $counts['action'] ? 't-danger' : 't-success' }}">
            <div class="tg-label">Need action now</div>
            <div class="tg-big tone-text">{{ $counts['action'] }}</div>
        </div>
    </div>

    {{-- SETIAP KOLAM --}}
    <div class="tg-card">
        <h2 class="tg-h2">All ponds</h2>
        <p class="tg-sub" style="margin-bottom: .75rem;">Same analysis as each pond's Overview. Click a pond for details.</p>
        <div style="overflow-x: auto;">
            <table class="tg-table">
                <thead>
                    <tr>
                        <th>Pond</th><th>Status</th><th>Health</th><th>Water now</th><th>Top risk</th>
                        <th>Fish weight</th><th>AI check</th><th>Last reading</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $row)
                        @php
                            $a = $row['a']; $snap = $a['snapshot']; $score = $a['health']['score'] ?? null; $ai = $a['ai_check'];
                            $connTone = ['online' => 't-success', 'stale' => 't-warning', 'offline' => 't-danger', 'no-data' => 't-gray'][$snap['connection']];
                            $connText = ['online' => 'Live', 'stale' => 'Delayed', 'offline' => 'Offline', 'no-data' => 'No data'][$snap['connection']];
                            $top = collect($a['risks'])->first();
                            $topTone = ['critical' => 't-danger', 'warning' => 't-warning', 'watch' => 't-info'][$top['severity'] ?? ''] ?? 't-success';
                            $url = \App\Filament\Pages\FishGrowthAnalysis::getUrl(['pond' => $row['pond']->device_id]);
                        @endphp
                        <tr>
                            <td>
                                <a href="{{ $url }}" style="font-weight: 700; color: rgb(var(--primary-500));">{{ $row['pond']->pond_name }}</a>
                                <div class="tg-tiny">{{ $row['pond']->user?->username ?? 'No owner' }}</div>
                            </td>
                            <td><span class="tg-badge tone-bg {{ $connTone }}">{{ $connText }}</span></td>
                            <td>
                                @php $ht = $score === null ? 't-gray' : ($score >= 85 ? 't-success' : ($score >= 60 ? 't-warning' : 't-danger')); @endphp
                                <span class="tg-badge tone-bg {{ $ht }}">{{ $score ?? '—' }}{{ $score !== null ? '/100' : '' }}</span>
                            </td>
                            <td class="tg-tiny">{{ $a['summary'] ?? '—' }}</td>
                            <td>
                                @if ($top)
                                    <span class="tg-badge tone-bg {{ $topTone }}">{{ $top['title'] }}</span>
                                @else
                                    <span class="tg-badge tone-bg t-success">None</span>
                                @endif
                            </td>
                            <td class="tg-num">{{ $a['growth']['current_weight'] }} g <span class="tg-tiny">/ {{ (int) $a['growth']['target_weight'] }} g</span></td>
                            <td>
                                @if ($ai)
                                    <span class="tg-badge tone-bg {{ $ai['risk_agrees'] && $ai['weight_agrees'] ? 't-success' : 't-warning' }}">
                                        {{ $ai['risk_agrees'] && $ai['weight_agrees'] ? '✓ Agrees' : '! Disagrees' }}
                                    </span>
                                    <div class="tg-tiny">{{ $ai['risk_status'] }} · {{ $ai['ml_weight'] }} g</div>
                                @else
                                    <span class="tg-tiny">—</span>
                                @endif
                            </td>
                            <td class="tg-tiny">{{ $snap['latest_at']?->diffForHumans() ?? 'Never' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="tg-tiny">No ponds yet. Add one under Pond Devices.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
</x-filament-panels::page>
