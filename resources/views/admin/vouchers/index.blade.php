@use('App\Support\Rupiah')
@use('App\VoucherType')

<x-layouts.admin title="Voucer">
    <x-slot:actions>
        <april:button-link href="{{ route('admin.vouchers.create') }}" size="none" class="h-11 px-4 sm:h-10">Tambah voucer</april:button-link>
    </x-slot:actions>

    <section aria-label="Daftar voucer" class="overflow-hidden rounded-lg border border-border bg-card text-card-foreground">
        @if ($totalVouchers > 0 || $search)
            <form method="GET" action="{{ route('admin.vouchers.index') }}" role="search" class="flex flex-col gap-2 border-b border-border p-3 sm:flex-row sm:items-center">
                <div class="relative min-w-0 flex-1">
                    <x-lucide-search class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
                    <april:input type="search" name="search" value="{{ $search }}" maxlength="100" placeholder="Cari nama voucer atau menu hadiah" aria-label="Cari voucer" class="h-11 pl-9 sm:h-10" />
                </div>
                <div class="flex items-center gap-2">
                    <april:button type="submit" variant="outline" size="none" class="h-11 flex-1 px-4 sm:h-10 sm:flex-none">Cari</april:button>
                    @if ($search)
                        <april:button-link href="{{ route('admin.vouchers.index') }}" variant="outline" size="none" class="h-11 flex-1 px-4 sm:h-10 sm:flex-none">Reset</april:button-link>
                    @endif
                </div>
            </form>
        @endif

        @if ($vouchers->isEmpty())
            <div class="px-4 py-12 text-center sm:px-6">
                @if ($totalVouchers === 0)
                    <p class="font-serif text-lg">Belum ada voucer</p>
                    <p class="mx-auto mt-1 max-w-md text-sm text-muted-foreground">Voucer adalah hadiah yang bisa ditukar member dengan poin, misalnya gratis satu kopi atau potongan harga.</p>
                    <april:button-link href="{{ route('admin.vouchers.create') }}" size="none" class="mt-4 h-11 px-4 sm:h-10">Tambah voucer pertama</april:button-link>
                @else
                    <p class="font-serif text-lg">Tidak ada voucer yang cocok dengan “{{ $search }}”</p>
                    <p class="mt-1 text-sm text-muted-foreground">Ubah kata kunci pencarian, atau tampilkan semua voucer.</p>
                    <april:button-link href="{{ route('admin.vouchers.index') }}" variant="outline" size="none" class="mt-4 h-11 px-4 sm:h-10">Hapus pencarian</april:button-link>
                @endif
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <caption class="sr-only">Daftar voucer, yang terbaru di atas</caption>
                    <thead>
                        <tr class="border-b border-border text-left text-muted-foreground">
                            <th scope="col" class="w-1/2 px-4 py-3 font-medium sm:px-6">Voucer</th>
                            <th scope="col" class="px-4 py-3 font-medium sm:px-6">Poin</th>
                            <th scope="col" class="hidden px-4 py-3 font-medium md:table-cell sm:px-6">Kuota</th>
                            <th scope="col" class="px-4 py-3 font-medium sm:px-6">Status</th>
                            <th scope="col" class="px-4 py-3 sm:px-6"><span class="sr-only">Aksi</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        @foreach ($vouchers as $voucher)
                            <tr>
                                <td class="max-w-0 px-4 py-3 sm:px-6">
                                    <p class="truncate font-medium">{{ $voucher->name }}</p>
                                    <p class="truncate text-xs text-muted-foreground">
                                        @if ($voucher->type === VoucherType::FreeItem)
                                            Gratis: {{ $voucher->menuItem?->name }}
                                        @else
                                            Diskon {{ Rupiah::format($voucher->discount_amount) }}
                                        @endif
                                        · berlaku {{ $voucher->valid_days }} hari setelah diklaim
                                        @if ($voucher->daily_claim_limit !== null)
                                            · maks. {{ $voucher->daily_claim_limit }}/hari per member
                                        @endif
                                    </p>
                                </td>
                                <td class="px-4 py-3 tabular-nums sm:px-6">{{ $voucher->points_cost }}</td>
                                <td class="hidden px-4 py-3 tabular-nums md:table-cell sm:px-6">{{ $voucher->quota ?? 'Tanpa batas' }}</td>
                                <td class="px-4 py-3 sm:px-6">{{ $voucher->statusLabel() }}</td>
                                <td class="px-4 py-3 text-right sm:px-6">
                                    <april:button-link href="{{ route('admin.vouchers.edit', $voucher) }}" variant="outline" size="none" class="h-11 px-3 sm:h-9">
                                        Ubah<span class="sr-only"> {{ $voucher->name }}</span>
                                    </april:button-link>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <x-pagination :paginator="$vouchers" />
        @endif
    </section>
</x-layouts.admin>
