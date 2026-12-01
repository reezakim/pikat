<?php

namespace App\Filament\Admin\Resources;

use App\Enums\RoleName;
use App\Filament\Admin\Actions\AccountActions;
use App\Filament\Admin\Resources\UserResource\Pages\ManageUsers;
use App\Filament\Admin\Resources\UserResource\Pages\ViewUser;
use App\Filament\Support\FotoProfil;
use App\Filament\Support\Jalankan;
use App\Models\Role;
use App\Models\User;
use App\Services\AccountHistory;
use App\Services\AccountManager;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use UnitEnum;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $slug = 'pengguna';

    protected static ?string $modelLabel = 'pengguna';

    protected static ?string $pluralModelLabel = 'Pengguna';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|UnitEnum|null $navigationGroup = 'Admin';

    /** Toolman dan Kaprog hanya melihat akun siswa. */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->unless(
            auth()->user()?->hasRole(RoleName::Admin),
            fn (Builder $query) => $query->whereRelation('role', 'name', RoleName::Student->value),
        );
    }

    public static function form(Schema $schema): Schema
    {
        $isAdmin = (bool) auth()->user()?->hasRole(RoleName::Admin);

        return $schema->columns(1)->components([
            TextInput::make('name')->label('Nama')->required()->maxLength(255),
            TextInput::make('username')->label('Nama pengguna')->required()->maxLength(50)
                ->regex('/^[A-Za-z0-9._-]+$/')
                ->disabled(fn (string $operation): bool => $operation === 'edit' && ! $isAdmin)
                ->unique(ignoreRecord: true)
                ->dehydrateStateUsing(fn (string $state) => Str::lower($state))
                ->mutateStateForValidationUsing(fn (?string $state) => Str::lower((string) $state))
                ->helperText('Dipakai untuk masuk. Huruf, angka, titik, garis.'),
            Select::make('role_id')->label('Peran')->required()
                ->options(fn (): array => Role::query()->orderBy('id')->get()
                    ->filter(fn (Role $role) => auth()->user()->can('createWithRole', [User::class, $role->name]))
                    ->mapWithKeys(fn (Role $role) => [$role->id => $role->name->getLabel()])->all())
                ->live()
                ->default(fn () => Role::idFor(RoleName::Student)),
            TextInput::make('password')->label('Kata sandi')->password()->revealable()
                ->required(fn (string $operation) => $operation === 'create')
                ->minLength(10)->maxLength(72)->autocomplete('new-password')
                ->helperText(fn (string $operation) => $operation === 'create' ? 'Minimal 10 karakter.' : 'Kosongkan bila tidak diganti.'),
            TextInput::make('student_number')->label('NIS')
                ->rule('regex:/^[0-9]{1,20}$/')
                ->unique(ignoreRecord: true)
                ->validationMessages(['regex' => AccountManager::NIS_FORMAT, 'unique' => AccountManager::NIS_TAKEN]),
            TextInput::make('class_name')->label('Kelas')->maxLength(50)
                ->required(fn (Get $get): bool => (int) $get('role_id') === Role::idFor(RoleName::Student))
                ->validationMessages(['required' => AccountManager::CLASS_REQUIRED])
                // Memakai kelas yang sudah ada supaya satu kelas tidak ditulis dengan beberapa ejaan.
                ->datalist(fn (): array => User::query()->whereNotNull('class_name')->distinct()->orderBy('class_name')->pluck('class_name')->all()),
            FotoProfil::isian(),
            Toggle::make('is_active')->label('Aktif')->default(true)
                ->helperText('Akun nonaktif tidak dapat masuk.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => app(AccountHistory::class)->addFlag($query))
            ->columns([
                ImageColumn::make('foto')->label('Foto')->circular()->imageSize(40)
                    ->state(fn (User $record): string => filament()->getUserAvatarUrl($record)),
                TextColumn::make('name')->label('Nama')->searchable()->sortable(),
                TextColumn::make('username')->label('Nama pengguna')->searchable(),
                TextColumn::make('role.name')->label('Peran'),
                TextColumn::make('class_name')->label('Kelas')->placeholder('-')->searchable(),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
                TextColumn::make('last_login_at')->label('Terakhir masuk')->dateTime('j M Y H.i')->placeholder('Belum pernah'),
            ])
            ->filters([
                SelectFilter::make('role_id')->label('Peran')
                    ->options(fn () => Role::all()->mapWithKeys(fn (Role $role) => [$role->id => $role->name->getLabel()])->all()),
                TernaryFilter::make('is_active')->label('Aktif'),
            ])
            ->defaultSort('name')
            ->recordActions([
                Action::make('profil')->label('Profil')->icon(Heroicon::OutlinedIdentification)
                    ->visible(fn (User $record): bool => $record->isStudent() && auth()->user()->can('view', $record))
                    ->url(fn (User $record): string => self::getUrl('profil', ['record' => $record])),
                EditAction::make()->label('Ubah')
                    ->using(function (EditAction $action, User $record, array $data, AccountManager $accounts): User {
                        $user = Jalankan::coba($action, fn () => $accounts->update($record, $data, auth()->user()));
                        FotoProfil::buangSementara($data['avatar'] ?? null);

                        return $user;
                    }),
                AccountActions::hapus(),
            ])
            ->emptyStateHeading('Tidak ada pengguna')
            ->emptyStateDescription(fn (): string => match (true) {
                (bool) auth()->user()?->hasRole(RoleName::Admin) => 'Ubah pencarian, atau buat akun lewat tombol di kanan atas. Periksa peran sebelum menyimpan.',
                (bool) auth()->user()?->can('create', User::class) => 'Ubah pencarian, atau buat akun siswa lewat tombol di kanan atas.',
                default => 'Ubah pencarian.',
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageUsers::route('/'),
            'profil' => ViewUser::route('/{record}/profil'),
        ];
    }
}
