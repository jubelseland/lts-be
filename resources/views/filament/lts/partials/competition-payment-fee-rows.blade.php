@if ($payment->receiver_net_amount !== null)
    <div>
        <dt class="text-sm text-gray-500 dark:text-gray-400">Total yang harus ditransfer SSB</dt>
        <dd class="font-semibold text-gray-950 dark:text-white">{{ \App\Support\RupiahFormatter::format($payment->grossAmount()) }}</dd>
    </div>
    <div>
        <dt class="text-sm text-gray-500 dark:text-gray-400">
            MDR QRIS ({{ \App\Support\BasisPointFormatter::format((int) $payment->mdr_basis_points) }}) · SSB menanggung {{ \App\Support\BasisPointFormatter::format((int) $payment->payer_share_basis_points) }}
        </dt>
        <dd class="font-medium text-gray-950 dark:text-white">{{ \App\Support\RupiahFormatter::format((int) $payment->mdr_amount) }}</dd>
    </div>
    @if ($payment->platform_fee_amount > 0)
        <div>
            <dt class="text-sm text-gray-500 dark:text-gray-400">Fee platform (terutang oleh LTS)</dt>
            <dd class="font-medium text-gray-950 dark:text-white">{{ \App\Support\RupiahFormatter::format((int) $payment->platform_fee_amount) }}</dd>
        </div>
    @endif
    <div>
        <dt class="text-sm text-gray-500 dark:text-gray-400">Diterima bersih LTS</dt>
        <dd class="font-medium text-gray-950 dark:text-white">{{ \App\Support\RupiahFormatter::format($payment->netReceivedAmount()) }}</dd>
    </div>
@endif
