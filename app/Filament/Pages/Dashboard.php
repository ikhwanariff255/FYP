<?php

namespace App\Filament\Pages;

use App\Models\PondDevice;
use App\Services\PondAnalysisService;

/**
 * Ringkasan semua kolam untuk pentadbir. Butiran setiap kolam di halaman Pond Analysis
 * (sumber data yang sama: PondAnalysisService), supaya nombor sentiasa sepadan.
 */
class Dashboard extends \Filament\Pages\Dashboard
{
    protected static string $view = 'filament.pages.dashboard';
    protected static ?string $navigationIcon = 'heroicon-o-squares-2x2';
    protected static ?string $navigationLabel = 'All Ponds';
    protected static ?int $navigationSort = -1;

    // Penternak terus ke halaman "My Pond"; papan pemuka penuh untuk pentadbir sahaja
    public function mount(): void
    {
        if (! auth()->user()->isAdmin()) {
            $this->redirect(FishGrowthAnalysis::getUrl());
        }
    }

    public static function shouldRegisterNavigation(): bool
    {
        return (bool) auth()->user()?->isAdmin();
    }

    public function getTitle(): string
    {
        return 'All Ponds';
    }

    public function getWidgets(): array
    {
        return [];
    }

    protected function getViewData(): array
    {
        $service = app(PondAnalysisService::class);

        $rows = PondDevice::with('user')->orderBy('pond_name')->get()
            ->map(fn (PondDevice $pond) => ['pond' => $pond, 'a' => $service->analyse($pond)]);

        return [
            'rows'   => $rows,
            'counts' => [
                'total'   => $rows->count(),
                'online'  => $rows->filter(fn ($r) => $r['a']['snapshot']['connection'] === 'online')->count(),
                'offline' => $rows->filter(fn ($r) => in_array($r['a']['snapshot']['connection'], ['offline', 'no-data']))->count(),
                'action'  => $rows->filter(fn ($r) => collect($r['a']['risks'])->contains('severity', 'critical'))->count(),
            ],
        ];
    }
}
