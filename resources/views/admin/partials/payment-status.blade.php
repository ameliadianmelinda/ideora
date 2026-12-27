{{-- Status badge of a payment. Expects $payment. --}}
@switch ($payment->result())
    @case('success') <x-dash.badge variant="emerald" dot>Berhasil</x-dash.badge> @break
    @case('waiting') <x-dash.badge variant="amber" dot>Menunggu</x-dash.badge> @break
    @default <x-dash.badge variant="red" dot>Gagal</x-dash.badge>
@endswitch
