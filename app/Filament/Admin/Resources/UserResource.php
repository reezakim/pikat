<?php

namespace App\Filament\Admin\Resources;

use App\Enums\BulkTarget;
use App\Enums\RoleName;
use App\Filament\Admin\Actions\AccountActions;
use App\Filament\Admin\Actions\ArchiveActions;
use App\Filament\Admin\Actions\HapusMassal;
use App\Filament\Admin\Clusters\Pengaturan;
use App\Filament\Admin\Filters\ClassFilters;
use App\Filament\Admin\Pages\ProfilSaya;
use App\Filament\Admin\Resources\UserResource\Pages\ManageUsers;
use App\Filament\Admin\Resources\UserResource\Pages\ViewUser;
use App\Filament\Support\FotoProfil;
use App\Filament\Support\Jalankan;
use App\Models\Role;
use App\Models\User;
use App\Policies\UserPolicy;
use App\Services\AccountManager;
use App\Services\MeaningfulHistory;
use App\Support\Kelas;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use UnitEnum;

class UserResource extends Resource
{
    public const BELUM_RAPI = 'Kelas belum rapi';

    protected static ?string $model = User::class;

    protected static ?string $slug = 'pengguna';

    protected static ?string $modelLabel = 'pengguna';

    protected static ?string $pluralModelLabel = 'Pengguna';

    protected static ?string $cluster = Pengaturan::class;

    protected static ?string $recordTitleAttribute = 'name';

    protected static bool $isGloballySearchable = true;

    protected static int $globalSearchResultsLimit = 6;

    protected static ?bool $isGlobalSearchForcedCaseInsensitive = true;

    protected static ?int $globalSearchSort = 3;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|UnitEnum|null $navigationGroup = null;

    protected static ?int $navigationSort = 5;

    /** @return array<string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'username', 'class_name', 'student_number'];
    }

    public static function getGlobalSearchEloquentQuery(): Builder
    {
        return static::getEloquentQuery()
            ->select(['users.id', 'users.role_id', 'users.name', 'users.username', 'users.class_name', 'users.student_number', 'users.archived_at'])
            ->with(['role:id,name'])
            ->unless(auth()->user()?->can('viewArchive', User::class), fn (Builder $query) => $query->active());
    }

    /** @return array<string, string> */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        /** @var User $record */
        return [
            'Username' => $record->username,
            'Keterangan' => $record->keteranganPeminjam(),
        ];
    }

    public static function getGlobalSearchResultUrl(Model $record): ?string
    {
        if (! static::canView($record)) {
            return null;
        }

        /** @var User $record */
        return ($record->isStudent() || $record->isTeacher())
            ? static::getUrl('profil', ['record' => $record])
            : static::getUrl('index', ['tableSearch' => $record->username]);
    }

    /** Toolman dan Kaprog hanya melihat akun siswa dan Guru, sama dengan UserPolicy::view(). */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->unless(
            auth()->user()?->hasRole(RoleName::Admin),
            fn (Builder $query) => $query->whereHas('role', fn (Builder $role) => $role->whereIn('name', UserPolicy::DILIHAT_PETUGAS)),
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
                // Toolman tidak bisa mengubah peran. AccountManager juga mengabaikannya.
                ->disabled(fn (string $operation): bool => $operation === 'edit' && ! $isAdmin)
                ->options(fn (): array => Role::query()->get()
                    ->sortBy(fn (Role $role): int => (int) array_search($role->name, RoleName::displayOrder(), true))
                    ->filter(fn (Role $role) => auth()->user()->can('createWithRole', [User::class, $role->name]))
                    ->mapWithKeys(fn (Role $role) => [$role->id => $role->name->getLabel()])->all())
                ->live()
                ->default(fn () => Role::idFor(RoleName::Student)),
            TextInput::make('password')->label('Kata sandi')->password()->revealable()
                ->required(fn (string $operation) => $operation === 'create')
                ->minLength(10)->maxLength(72)->autocomplete('new-password')
                ->helperText(fn (string $operation) => $operation === 'create' ? 'Minimal 10 karakter.' : 'Kosongkan bila tidak diganti.')
                // AccountManager juga menolaknya. Di Profil saya kata sandi lama wajib diisi.
                ->hidden(fn (?User $record): bool => self::akunSendiri($record)),
            Text::make(fn (): HtmlString => new HtmlString('Kata sandi akun sendiri diganti lewat <a class="pikat-tautan" href="'
                .e(ProfilSaya::getUrl()).'">Profil saya</a>, dengan kata sandi lama.'))
                ->key('sandiSendiri')
                ->visible(fn (?User $record): bool => self::akunSendiri($record)),
            TextInput::make('student_number')->label('NIS')
                ->hidden(fn (Get $get): bool => self::untukGuru($get))
                ->rule('regex:/^[0-9]{1,20}$/')
                ->unique(ignoreRecord: true)
                ->validationMessages(['regex' => AccountManager::NIS_FORMAT, 'unique' => AccountManager::NIS_TAKEN]),
            TextInput::make('class_name')->label('Kelas')->maxLength(50)
                ->hidden(fn (Get $get): bool => self::untukGuru($get))
                ->required(fn (Get $get): bool => (int) $get('role_id') === Role::idFor(RoleName::Student))
                ->validationMessages(['required' => AccountManager::CLASS_REQUIRED])
                ->live(onBlur: true)
                ->helperText(fn (?string $state): string => self::bacaanKelas($state))
                // Memakai kelas yang sudah ada supaya satu kelas tidak ditulis dengan beberapa ejaan.
                ->datalist(fn (): array => User::query()->active()->whereNotNull('class_name')->distinct()->orderBy('class_name')->pluck('class_name')->all()),
            FotoProfil::isian(),
        ]);
    }

    /** Guru tidak punya NIS dan kelas. AccountManager menyimpannya null juga bila dikirim paksa. */
    private static function untukGuru(Get $get): bool
    {
        return Role::query()->find((int) $get('role_id'))?->name === RoleName::Teacher;
    }

    private static function akunSendiri(?User $record): bool
    {
        return $record !== null && $record->is(auth()->user());
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => app(MeaningfulHistory::class)->addAccountFlag($query)
                ->withOtherActivePeerFlag()->with('archiver')
                // Untuk Admin, akun arsip dipisahkan lewat tab.
                ->unless(auth()->user()?->can('viewArchive', User::class), fn (Builder $query) => $query->active()))
            ->columns([
                ImageColumn::make('foto')->label('Foto')->circular()->imageSize(40)
                    ->state(fn (User $record): string => filament()->getUserAvatarUrl($record)),
                TextColumn::make('name')->label('Nama')->searchable()->sortable(),
                TextColumn::make('username')->label('Nama pengguna')->searchable(['username', 'student_number'])
                    ->description(fn (User $record): ?string => filled($record->student_number) && $record->student_number !== $record->username
                        ? "NIS {$record->student_number}"
                        : null),
                TextColumn::make('role.name')->label('Peran'),
                TextColumn::make('class_name')->label('Kelas')->placeholder('-')
                    ->searchable(query: fn (Builder $query, string $search) => $query->classMatches($search))
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderByClass($direction))
                    ->description(fn (User $record): ?string => $record->hasUntidyClass() ? self::BELUM_RAPI : null),
                TextColumn::make('last_login_at')->label('Terakhir masuk')->dateTime('j M Y H.i')->placeholder('Belum pernah'),
                TextColumn::make('archived_at')->label('Diarsipkan')->dateTime('j M Y H.i')->wrap()
                    ->visible(fn ($livewire): bool => $livewire instanceof ManageUsers && $livewire->activeTab === ManageUsers::TAB_ARSIP)
                    ->description(fn (User $record): string => collect([$record->archiver?->name, $record->archive_reason])->filter()->implode(': ')),
            ])
            ->filters([
                ...ClassFilters::semua(),
            ], layout: FiltersLayout::AboveContent)
            // Satu klik langsung menyaring, tanpa tombol Terapkan.
            ->deferFilters(false)
            ->defaultSort(fn (Builder $query): Builder => $query->orderByRole()->orderByClass()->orderBy('users.name'))
            ->recordActions([
                Action::make('profil')->label('Profil')->icon(Heroicon::OutlinedIdentification)
                    ->visible(fn (User $record): bool => ($record->isStudent() || $record->isTeacher()) && auth()->user()->can('view', $record))
                    ->url(fn (User $record): string => self::getUrl('profil', ['record' => $record])),
                EditAction::make()->label('Ubah')
                    ->using(function (EditAction $action, User $record, array $data, AccountManager $accounts): User {
                        $user = Jalankan::coba($action, fn () => $accounts->update($record, $data, auth()->user()));
                        FotoProfil::buangSementara($data['avatar'] ?? null);

                        return $user;
                    }),
                ArchiveActions::arsipkan(),
                ArchiveActions::pulihkan(),
                AccountActions::hapus(),
            ])
            ->toolbarActions([HapusMassal::buat(BulkTarget::User)])
            ->emptyStateHeading('Tidak ada pengguna')
            ->emptyStateDescription(fn (): string => match (true) {
                (bool) auth()->user()?->hasRole(RoleName::Admin) => 'Ubah pencarian, atau buat akun lewat tombol di kanan atas. Periksa peran sebelum menyimpan.',
                (bool) auth()->user()?->can('create', User::class) => 'Ubah pencarian, atau buat akun siswa atau Guru lewat tombol di kanan atas.',
                default => 'Ubah pencarian.',
            });
    }

    private static function bacaanKelas(?string $teks): string
    {
        $kelas = Kelas::baca($teks);

        return match (true) {
            $kelas !== null => "Terbaca: tingkat {$kelas->tingkat}, {$kelas->rombelLengkap()}.",
            filled($teks) => self::BELUM_RAPI.'. Tulis seperti XI TKJ 1 supaya masuk filter kelas.',
            default => 'Contoh: XI TKJ 1.',
        };
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageUsers::route('/'),
            'profil' => ViewUser::route('/{record}/profil'),
        ];
    }
}
