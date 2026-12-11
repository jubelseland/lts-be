@php
    use App\Enums\BillingCycle;
    use App\Enums\SubscriptionFeature;
    use App\Enums\SubscriptionInvoiceStatus;
    use App\Support\RupiahFormatter;

    $formatDate = fn ($date): string => $date->locale('id')->translatedFormat('j F Y');
@endphp

<x-filament-panels::page>
    <x-filament::section heading="Paket Anda">
        @if ($subscription === null)
            <p class="text-sm text-gray-600">SSB ini belum diberi paket. Belum ada tagihan.</p>
        @else
            <dl class="grid gap-4 text-sm sm:grid-cols-3">
                <div>
                    <dt class="text-gray-500">Paket</dt>
                    <dd class="text-base font-semibold text-gray-900">{{ $subscription->plan->name }}</dd>
                </div>
                <div>
                    <dt class="text-gray-500">Siklus</dt>
                    <dd class="text-base font-semibold text-gray-900">
                        {{ $subscription->billing_cycle->getLabel() }}
                        @if ($subscription->billing_cycle === BillingCycle::Monthly)
                            ({{ $subscription->month_count }} bulan)
                        @endif
                    </dd>
                </div>
                <div>
                    <dt class="text-gray-500">{{ $subscription->trial_ends_on !== null ? 'Trial sampai' : 'Aktif sampai' }}</dt>
                    <dd class="text-base font-semibold text-gray-900">{{ $subscription->active_until !== null ? $formatDate($subscription->active_until) : 'Belum aktif' }}</dd>
                </div>
            </dl>
        @endif

        @if ($isAdmin && $subscription?->nextPlan !== null)
            <p class="mt-4 text-sm text-gray-600">
                Mulai tagihan berikutnya: {{ $subscription->nextPlan->name }} · {{ $subscription->next_billing_cycle->getLabel() }}@if ($subscription->next_billing_cycle === BillingCycle::Monthly) ({{ $subscription->next_month_count }} bulan)@endif.
            </p>
        @endif

        @unless ($isAdmin)
            <p class="mt-4 text-sm text-gray-600">Hubungi admin SSB untuk urusan tagihan dan pembayaran.</p>
        @endunless
    </x-filament::section>

    @if ($invoice !== null)
        <x-filament::section heading="Tagihan yang harus dibayar">
            @if ($rejectionReason !== null)
                <div class="mb-4 rounded-lg border border-danger-200 bg-danger-50 px-4 py-3 text-sm text-danger-800">
                    Bukti sebelumnya ditolak: {{ $rejectionReason }}
                </div>
            @endif

            <div class="grid gap-6 lg:grid-cols-2">
                <dl class="space-y-2 text-sm">
                    <div class="flex justify-between gap-4"><dt class="text-gray-500">Nomor</dt><dd class="font-medium text-gray-900">{{ $invoice->number }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-gray-500">Paket</dt><dd class="font-medium text-gray-900">{{ $invoice->plan_name }} · {{ $invoice->month_count }} bulan</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-gray-500">Jatuh tempo</dt><dd class="font-medium text-gray-900">{{ $formatDate($invoice->due_on) }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-gray-500">Harga paket</dt><dd class="font-medium text-gray-900">{{ RupiahFormatter::format($invoice->price_amount) }}</dd></div>
                    @if ($invoice->payer_fee_amount > 0)
                        <div class="flex justify-between gap-4"><dt class="text-gray-500">Biaya MDR QRIS</dt><dd class="font-medium text-gray-900">{{ RupiahFormatter::format($invoice->payer_fee_amount) }}</dd></div>
                    @endif
                    <div class="flex justify-between gap-4 border-t border-gray-200 pt-2"><dt class="font-semibold text-gray-900">Total transfer</dt><dd class="text-lg font-bold text-gray-900">{{ RupiahFormatter::format($invoice->total_amount) }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-gray-500">Status</dt><dd><x-filament::badge :color="$invoice->status->getColor()">{{ $invoice->status->getLabel() }}</x-filament::badge></dd></div>
                </dl>

                <div class="text-center text-sm text-gray-600">
                    @if ($invoice->status === SubscriptionInvoiceStatus::PendingVerification)
                        <p>Bukti sudah terkirim. Platform sedang memeriksa pembayaran Anda.</p>
                    @elseif ($qris === null)
                        <p>QRIS pembayaran belum tersedia. Hubungi admin Platform.</p>
                    @else
                        <img src="{{ $qris->photoUrl() }}" alt="QRIS {{ $qris->name }}" class="mx-auto w-full max-w-64 rounded-lg border border-gray-200">
                        <p class="mt-2 font-medium text-gray-900">{{ $qris->name }}</p>
                        <p class="mt-1">Bayar tepat sesuai total, lalu unggah buktinya.</p>
                    @endif
                </div>
            </div>
        </x-filament::section>
    @endif

    @if ($otherPlans->isNotEmpty())
        <x-filament::section heading="Ganti paket">
            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                @foreach ($otherPlans as $plan)
                    <div class="flex flex-col gap-3 rounded-xl border border-gray-200 p-4" wire:key="plan-{{ $plan->id }}">
                        <div>
                            <p class="text-base font-semibold text-gray-900">{{ $plan->name }}</p>
                            <p class="text-sm text-gray-600">{{ RupiahFormatter::format($plan->monthly_price) }} per bulan · {{ RupiahFormatter::format($plan->yearly_price) }} per tahun</p>
                        </div>

                        <ul class="grow list-inside list-disc text-sm text-gray-600">
                            @foreach (SubscriptionFeature::cases() as $feature)
                                @if ($plan->hasFeature($feature))
                                    <li>{{ $feature->getLabel() }}</li>
                                @endif
                            @endforeach
                        </ul>

                        <div>{{ ($this->changePlanAction)(['plan' => $plan->id]) }}</div>
                    </div>
                @endforeach
            </div>
        </x-filament::section>
    @endif

    @if ($isAdmin)
        {{ $this->table }}
    @endif
</x-filament-panels::page>
