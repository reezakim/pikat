<dl class="pikat-ringkasan">
    <div>
        <dt>Barang</dt>
        <dd>
            @foreach ($barang as $item)
                <span class="pikat-baris">{{ $item->name }}</span>
            @endforeach
        </dd>
    </div>
</dl>
