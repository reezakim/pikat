{{-- Pindah peran di ruang demo sendiri (P35), di menu pengguna. Hanya untuk akun ruang demo. --}}
@foreach (\App\Services\RuangDemo::PERAN as $peran => [$nama, $role])
    @continue(auth()->user()->hasRole($role))
    <x-filament::dropdown.list.item
        tag="form"
        method="post"
        :action="route('demo.peran', ['peran' => $peran])"
        icon="heroicon-o-arrows-right-left"
        :data-demo-peran="$peran"
    >
        Lihat sebagai {{ $role->getLabel() }}
    </x-filament::dropdown.list.item>
@endforeach
