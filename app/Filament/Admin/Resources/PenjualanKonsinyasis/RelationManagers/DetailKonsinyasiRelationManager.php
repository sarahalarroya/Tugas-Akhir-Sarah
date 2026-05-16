<?php

namespace App\Filament\Admin\Resources\PenjualanKonsinyasis\RelationManagers;

use App\Models\Barang;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Columns\TextColumn;
use Filament\Actions\Action;
use Illuminate\Validation\ValidationException;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Grid;

class DetailKonsinyasiRelationManager extends RelationManager
{
    protected static string $relationship = 'detailKonsinyasi';

    protected static ?string $title = 'Barang Titipan Konsinyasi';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Detail Barang')
                ->description('Masukkan barang yang dijual')
                ->icon('heroicon-o-cube')
                ->schema([
                    Grid::make(2)->schema([
                        Select::make('kategori_filter')
                            ->label('Kategori')
                            ->options(fn () => \App\Models\Kategori::orderBy('nama_kategori')->pluck('nama_kategori', 'id'))
                            ->searchable()
                            ->live()
                            ->dehydrated(false)
                            ->placeholder('Semua Kategori')
                            ->columnSpanFull(),

                        Select::make('barang_id')
                            ->label('Barang')
                            ->options(function ($get) {
                                $query = \App\Models\Barang::orderBy('nama_barang');
                                if ($get('kategori_filter')) {
                                    $query->where('kategori_id', $get('kategori_filter'));
                                }
                                return $query->pluck('nama_barang', 'id');
                            })
                            ->searchable()
                            ->required()
                            ->live()
                            ->afterStateUpdated(function ($state, callable $set) {
                                $barang = Barang::with('hargaBarang', 'kategori')->find($state);

                                if (! $barang) {
                                    $set('harga_konsinyasi', 0);
                                    $set('qty_titip', 1);
                                    $set('diskon', 0);
                                    $set('subtotal', 0);
                                    return;
                                }

                                $jenisMitra = $this->ownerRecord->mitra->jenisMitra ?? 'konsinyasi';

                                $harga = $barang->hargaBarang()
                                    ->where('jenis_mitra', $jenisMitra)
                                    ->value('harga') ?? 0;

                                $set('harga_konsinyasi', (int) $harga);
                                $set('qty_titip', 1);
                                $set('diskon', 0);
                                $set('subtotal', (int) $harga);
                            })
                            ->columnSpanFull(),

                        TextInput::make('qty_titip')
                            ->label('Qty')
                            ->numeric()
                            ->required()
                            ->default(1)
                            ->live()
                            ->afterStateUpdated(function ($state, callable $get, callable $set) {
                                $harga = (int) ($get('harga_konsinyasi') ?? 0);
                                $diskon = (int) ($get('diskon') ?? 0);
                                $set('subtotal', max(($harga * (int) $state) - $diskon, 0));
                            }),

                        TextInput::make('harga_konsinyasi')
                            ->label('Harga')
                            ->numeric()
                            ->required()
                            ->dehydrated()
                            ->live()
                            ->afterStateUpdated(function ($state, callable $get, callable $set) {
                                $qty = (int) ($get('qty_titip') ?? 0);
                                $diskon = (int) ($get('diskon') ?? 0);
                                $set('subtotal', max(((int) $state * $qty) - $diskon, 0));
                            }),

                        TextInput::make('diskon')
                            ->label('Diskon')
                            ->numeric()
                            ->default(0)
                            ->nullable()
                            ->live()
                            ->afterStateUpdated(function ($state, callable $get, callable $set) {
                                $harga = (int) ($get('harga_konsinyasi') ?? 0);
                                $qty = (int) ($get('qty_titip') ?? 0);
                                $set('subtotal', max(($harga * $qty) - (int) $state, 0));
                            }),

                        TextInput::make('subtotal')
                            ->label('Subtotal')
                            ->numeric()
                            ->disabled()
                            ->dehydrated(),
                    ]),
                ]),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('barang.kategori.nama_kategori')
                    ->label('Kategori'),

                TextColumn::make('barang.nama_barang')
                    ->label('Barang'),

                TextColumn::make('qty_titip')
                    ->label('Qty Titip'),

                TextColumn::make('harga_konsinyasi')
                    ->label('Harga')
                    ->money('IDR', locale: 'id_ID'),

                TextColumn::make('diskon')
                    ->label('Diskon')
                    ->money('IDR', locale: 'id_ID'),

                TextColumn::make('subtotal')
                    ->label('Subtotal')
                    ->money('IDR', locale: 'id_ID'),
            ])
            ->headerActions([
                Action::make('tambah')
                    ->label('Tambah Barang')
                    ->icon('heroicon-o-plus')
                    ->modalHeading('Tambah Barang Konsinyasi')
                    ->modalWidth('lg')
                    ->form(fn (Schema $schema) => $this->form($schema))
                    ->action(function (array $data) {
                        $barang = Barang::findOrFail($data['barang_id']);

                        if ((int) $data['qty_titip'] > (int) $barang->stok) {
                            throw ValidationException::withMessages([
                                'qty_titip' => "Stok {$barang->nama_lengkap} tidak mencukupi. Stok tersedia: {$barang->stok}",
                            ]);
                        }

                        $subtotalItem = ((int) $data['qty_titip'] * (int) $data['harga_konsinyasi']) - (int) ($data['diskon'] ?? 0);

                        if ($subtotalItem < 0) {
                            throw ValidationException::withMessages([
                                'diskon' => 'Diskon item tidak boleh melebihi subtotal barang.',
                            ]);
                        }

                        $mitra = $this->ownerRecord->mitra;
                        if ($mitra && $mitra->limit_piutang > 0) {
                            $limit = (float) $mitra->limit_piutang;
                            $aktif = (float) $mitra->piutang_aktif_konsinyasi;
                            $totalSaatIni = (float) $this->ownerRecord->total_barang;
                            
                            if (($aktif + $totalSaatIni + $subtotalItem) > $limit) {
                                $sisaLimit = max($limit - $aktif - $totalSaatIni, 0);
                                throw ValidationException::withMessages([
                                    'qty_titip' => 'Limit piutang terlampaui. Sisa kuota untuk transaksi ini: Rp ' . number_format($sisaLimit, 0, ',', '.'),
                                ]);
                            }
                        }

                        $data['subtotal'] = $subtotalItem;

                        $barang->decrement('stok', (int) $data['qty_titip']);

                        $this->getRelationship()->create($data);

                        $this->ownerRecord->hitungTotalKonsinyasi();
                        $this->ownerRecord->refresh();

                        // Auto-create Sales Order jika belum ada
                        if (!$this->ownerRecord->salesOrder) {
                            try {
                                \App\Models\SalesOrder::createFromPenjualanKonsinyasi($this->ownerRecord);
                            } catch (\Exception $e) {
                                \Illuminate\Support\Facades\Log::error("Failed to create Sales Order: {$e->getMessage()}");
                            }
                        }

                        $this->dispatch('refreshPenjualanKonsinyasiSummary');
                    }),
            ]);
    }
}