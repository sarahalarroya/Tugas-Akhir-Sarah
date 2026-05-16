<?php

namespace App\Filament\Admin\Resources\JurnalUmums;

use App\Filament\Admin\Resources\JurnalUmums\Pages\ListJurnalUmums;
use App\Filament\Admin\Resources\JurnalUmums\Pages\ViewJurnalUmum;
use App\Filament\Admin\Resources\JurnalUmums\Tables\JurnalUmumsTable;
use App\Models\JurnalDetail;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;

class JurnalUmumResource extends Resource
{
    protected static ?string $model = JurnalDetail::class;

    protected static bool $shouldRegisterNavigation = false;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document';

    protected static \UnitEnum|string|null $navigationGroup = 'Akuntansi';

    public static function form(Schema $schema): Schema
    {
        return $schema->schema([]);
    }

    public static function table(Table $table): Table
    {
        return JurnalUmumsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListJurnalUmums::route('/'),
        ];
    }
    public static function canCreate(): bool
    {
        return false;
    }
    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

}
