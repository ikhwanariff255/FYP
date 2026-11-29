<?php

namespace App\Filament\Pages\Pond;

use App\Services\PondAlertService;

class RisksActions extends BasePondPage
{
    protected static ?string $navigationIcon = 'heroicon-o-shield-exclamation';
    protected static ?string $navigationLabel = 'Risks & Actions';
    protected static ?int $navigationSort = 4;
    protected static ?string $slug = 'risks-actions';
    protected static ?string $title = 'Risks & Actions';
    protected static string $view = 'filament.pages.pond.risks-actions';

    // Lencana menu sisi: tahap amaran semasa kolam yang dipilih (dari cache amaran, tanpa analisis penuh)
    public static function getNavigationBadge(): ?string
    {
        return match (static::selectedPondLevel()) {
            'critical' => 'Critical',
            'warning'  => 'Warning',
            default    => null,
        };
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return static::selectedPondLevel() === 'critical' ? 'danger' : 'warning';
    }

    protected static function selectedPondLevel(): ?string
    {
        $id = session('selected_pond');

        return $id ? PondAlertService::levelFor((int) $id) : null;
    }
}
