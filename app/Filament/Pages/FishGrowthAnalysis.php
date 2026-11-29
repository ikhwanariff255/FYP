<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Pond\BasePondPage;
use App\Services\PondAlertService;

/**
 * "Overview" — ringkasan pantas kolam. Butiran penuh di halaman Water Quality,
 * Growth & Feeding dan Risks & Actions.
 */
class FishGrowthAnalysis extends BasePondPage
{
    protected static ?string $navigationIcon = 'heroicon-o-presentation-chart-line';
    protected static ?string $navigationLabel = 'Overview';
    protected static ?int $navigationSort = 1;
    protected static string $view = 'filament.pages.fish-growth-analysis';

    // Lencana menu sisi apabila peranti kolam yang dipilih luar talian
    public static function getNavigationBadge(): ?string
    {
        $id = session('selected_pond');

        return $id && PondAlertService::isOffline((int) $id) ? 'Offline' : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'gray';
    }

    public function getTitle(): string
    {
        return 'Pond Overview';
    }

    protected function getViewData(): array
    {
        return parent::getViewData() + ['telegram' => $this->telegramState()];
    }
}
