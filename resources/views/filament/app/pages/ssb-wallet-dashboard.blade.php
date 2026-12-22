@php
    $selectedPayoutAccount = $payoutAccountCards[0] ?? null;
    $withdrawAction = $canManage && $walletActions->get('requestWithdrawal')?->isVisible() ? $walletActions->get('requestWithdrawal') : null;
    $accountAction = $canManage && $walletActions->get('managePayoutAccounts')?->isVisible() ? $walletActions->get('managePayoutAccounts') : null;
    $rupiah = fn (int $amount): string => 'Rp ' . number_format($amount, 0, ',', '.');
@endphp

<div class="ssb-wallet space-y-6" x-data="{
    countUp(target) {
        return {
            value: 0,
            init() {
                if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                    this.value = target;

                    return;
                }

                const startedAt = performance.now();
                const duration = 900;
                const animate = (now) => {
                    const progress = Math.min((now - startedAt) / duration, 1);
                    this.value = Math.round(target * (1 - Math.pow(1 - progress, 3)));

                    if (progress < 1) {
                        requestAnimationFrame(animate);
                    }
                };

                requestAnimationFrame(animate);
            },
        };
    },
}">
    <div class="ssb-wallet__notice" role="note">
        <x-filament::icon icon="heroicon-o-information-circle" class="h-5 w-5 shrink-0" />
        <p>Saldo yang dapat ditarik sudah dikurangi saldo mengendap. Dana masuk setelah Platform memverifikasi pembayaran QRIS siswa, dan setiap penarikan diperiksa sebelum transfer diproses.</p>
    </div>

    <div class="ssb-wallet__overview">
        <div class="ssb-wallet__main-column">
            <section class="rounded-xl border border-gray-200 bg-white p-4 text-sm" aria-label="Kebijakan biaya pembayaran berlaku">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h3 class="font-semibold text-gray-900">Kebijakan Biaya Pembayaran Berlaku (Hanya Baca)</h3>
                    <span class="rounded-full bg-gray-100 px-2.5 py-0.5 text-xs font-medium text-gray-700">
                        Tagihan Siswa · {{ $feePolicy['source_label'] }}
                    </span>
                </div>
                <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <div><span class="text-xs text-gray-500">Biaya Platform</span><div class="font-semibold">{{ $feePolicy['platform_fee_label'] }}</div></div>
                    <div><span class="text-xs text-gray-500">Acuan Estimasi MDR QRIS</span><div class="font-semibold">{{ $feePolicy['mdr_label'] }}</div></div>
                    <div><span class="text-xs text-gray-500">Penanggung Biaya</span><div class="font-semibold">{{ $feePolicy['payer_label'] }}</div></div>
                    <div><span class="text-xs text-gray-500">Saldo Mengendap</span><div class="font-semibold">{{ $rupiah($summary['reserved']) }}</div></div>
                </div>
                <p class="mt-3 text-xs leading-relaxed text-gray-600">{{ $feePolicy['explanation'] }}</p>
            </section>

            <section class="ssb-wallet__recent" aria-labelledby="wallet-recent-heading">
                <div class="ssb-wallet__section-heading">
                    <div>
                        <h2 id="wallet-recent-heading">Transaksi terbaru</h2>
                        <p>Empat mutasi terakhir dari dompet SSB.</p>
                    </div>
                    <span class="ssb-wallet__count">{{ $transactions->count() }} terbaru</span>
                </div>

                @if ($transactions->isNotEmpty())
                    <div class="ssb-wallet__recent-list">
                        @foreach ($transactions as $transaction)
                            @php($isOut = $transaction->direction === \App\Models\SsbWalletEntry::DIRECTION_DEBIT)
                            <div class="ssb-wallet__recent-row">
                                <span class="ssb-wallet__transaction-icon {{ $isOut ? 'is-out' : 'is-in' }}">
                                    <x-filament::icon :icon="$isOut ? 'heroicon-o-arrow-up-right' : 'heroicon-o-arrow-down-left'" />
                                </span>
                                <div class="ssb-wallet__transaction-copy">
                                    <strong>{{ $transaction->typeLabel() }}</strong>
                                    <span>{{ $transaction->description }} · {{ $transaction->created_at->timezone($timezone)->locale('id')->translatedFormat('d M Y, H:i') }}</span>
                                </div>
                                <div class="ssb-wallet__transaction-amount {{ $isOut ? 'is-out' : 'is-in' }}">
                                    <strong>{{ $isOut ? '−' : '+' }}{{ $rupiah($transaction->amount) }}</strong>
                                    <span>{{ $transaction->statusLabel() }}</span>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="ssb-wallet__empty-recent">
                        <x-filament::icon icon="heroicon-o-arrows-right-left" />
                        <strong>Belum ada transaksi</strong>
                        <span>Dana masuk dari pembayaran siswa dan penarikan akan tampil di sini.</span>
                    </div>
                @endif
            </section>
        </div>

        <aside class="ssb-wallet__side-column">
            <div class="ssb-wallet__pocket-wrap" x-data="{
                cardRaised: false,
                detailsOpen: false,
                cardDirection: null,
                accountIndex: 0,
                accounts: @js($payoutAccountCards),
                get selectedAccount() {
                    return this.accounts[this.accountIndex] ?? null;
                },
                cycleAccount() {
                    this.detailsOpen = false;

                    if (this.accounts.length > 1) {
                        this.cardRaised = false;
                        this.cardDirection = this.cardDirection === 'forward' ? 'backward' : 'forward';
                        this.accountIndex = (this.accountIndex + 1) % this.accounts.length;
                        return;
                    }

                    this.cardRaised = ! this.cardRaised;
                },
                toggleDetails() {
                    this.detailsOpen = ! this.detailsOpen;
                    this.cardRaised = this.detailsOpen;
                },
            }" :class="{ 'is-raised': cardRaised, 'is-details-open': detailsOpen, 'is-dealing-forward': cardDirection === 'forward', 'is-dealing-backward': cardDirection === 'backward' }" aria-label="Kartu dompet SSB">
                <div class="ssb-wallet__pocket-cover" aria-hidden="true"></div>
                <div class="ssb-wallet__pocket-stack ssb-wallet__pocket-stack--back" aria-hidden="true"></div>
                <div class="ssb-wallet__pocket-stack ssb-wallet__pocket-stack--middle" aria-hidden="true"></div>
                <div class="ssb-wallet__pocket-stack ssb-wallet__pocket-stack--front" aria-hidden="true"></div>
                <div
                    class="ssb-wallet__pocket-card is-bank-card-default"
                    :class="selectedAccount ? `is-bank-card-${selectedAccount.card_theme}` : 'is-bank-card-default'"
                >
                    <button
                        type="button"
                        class="ssb-wallet__inserted-card-toggle"
                        x-on:click.stop="cycleAccount()"
                        :disabled="accounts.length === 0"
                        :aria-label="selectedAccount ? (accounts.length > 1 ? `Ganti rekening. ${selectedAccount.bank_code}, ${selectedAccount.is_default ? 'Rekening utama' : 'Rekening Anda'}, rekening ${accountIndex + 1} dari ${accounts.length}.` : `Angkat atau turunkan kartu ${selectedAccount.bank_code}.`) : 'Belum ada rekening pencairan.'"
                        :title="accounts.length > 1 ? 'Klik untuk ganti rekening' : (accounts.length === 1 ? 'Klik untuk angkat atau turunkan kartu' : 'Tambahkan rekening pencairan terlebih dahulu')"
                    ></button>
                    <div class="ssb-wallet__pocket-card-copy">
                        <div class="ssb-wallet__pocket-card-heading">
                            <span>{{ $ssbName }}</span>
                            <span class="ssb-wallet__pocket-card-bank">
                                <strong x-text="selectedAccount ? selectedAccount.bank_code : 'REKENING'">{{ $selectedPayoutAccount['bank_code'] ?? 'REKENING' }}</strong>
                                <span
                                    class="ssb-wallet__primary-account-badge"
                                    x-show="selectedAccount && selectedAccount.is_default"
                                    x-cloak
                                    title="Rekening utama"
                                    aria-label="Rekening utama"
                                    x-on:click.stop="cycleAccount()"
                                >
                                    <svg viewBox="0 0 16 16" fill="none" aria-hidden="true"><path d="m3.25 8.25 3 3 6.5-6.5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" /></svg>
                                </span>
                            </span>
                        </div>
                        <span class="sr-only" role="status" aria-live="polite" x-text="selectedAccount ? `${selectedAccount.bank_code}, ${selectedAccount.is_default ? 'rekening utama' : 'rekening Anda'}` : 'Belum ada rekening pencairan'"></span>
                        <div class="ssb-wallet__pocket-card-details" x-show="selectedAccount" x-cloak>
                            <span class="ssb-wallet__pocket-card-chip" aria-hidden="true">
                                <svg viewBox="0 0 42 30" fill="none">
                                    <rect x="1" y="1" width="40" height="28" rx="5" fill="currentColor" fill-opacity=".88" stroke="white" stroke-opacity=".72" />
                                    <path d="M14 1v8m14-8v8M14 21v8m14-8v8M1 10h12v10H1m40-10H29v10h12M14 9h14v12H14z" stroke="white" stroke-opacity=".74" stroke-width="1" />
                                </svg>
                            </span>
                            <span class="ssb-wallet__pocket-card-account">
                                <strong x-text="selectedAccount ? selectedAccount.account_number : ''">•••• 4324</strong>
                                <small x-text="selectedAccount ? selectedAccount.account_holder_name : ''">Nama pemilik rekening</small>
                            </span>
                            <span
                                class="ssb-wallet__card-network ssb-wallet__card-network--visa"
                                x-show="selectedAccount && selectedAccount.card_art === 'visa'"
                                x-cloak
                                role="img"
                                aria-label="Visa"
                            >VISA</span>
                            <span
                                class="ssb-wallet__card-network ssb-wallet__card-network--mastercard"
                                x-show="selectedAccount && selectedAccount.card_art === 'mastercard'"
                                x-cloak
                                role="img"
                                aria-label="Mastercard"
                            >
                                <i></i><i></i>
                            </span>
                        </div>
                    </div>
                </div>
                <div class="ssb-wallet__pocket">
                    <button type="button" class="ssb-wallet__pocket-toggle" x-on:click="toggleDetails()" :aria-pressed="detailsOpen.toString()" :aria-label="detailsOpen ? 'Tutup detail rekening' : 'Lihat detail rekening pencairan'"></button>
                    <svg class="ssb-wallet__pocket-stitch" viewBox="0 0 390 52" preserveAspectRatio="none" aria-hidden="true">
                        <path d="M0 18 C0 8 10 3 22 3 H56 C118 3 150 42 195 42 C240 42 272 3 334 3 H368 C380 3 390 8 390 18" fill="none" stroke="rgba(25, 58, 130, 0.86)" stroke-width="1.7" stroke-linecap="round" stroke-dasharray="1.7 4.1" />
                    </svg>
                    <div class="ssb-wallet__pocket-front-content" :inert="detailsOpen">
                        <div class="ssb-wallet__pocket-meta">
                            <span>Saldo dapat ditarik</span>
                            <span>Dalam proses <b x-data="countUp({{ (int) $summary['pending'] }})" x-text="'Rp ' + new Intl.NumberFormat('id-ID').format(value)">{{ $rupiah($summary['pending']) }}</b></span>
                        </div>
                        <strong class="ssb-wallet__pocket-amount" x-data="countUp({{ (int) $summary['withdrawable'] }})" x-text="'Rp ' + new Intl.NumberFormat('id-ID').format(value)">{{ $rupiah($summary['withdrawable']) }}</strong>
                        <span class="ssb-wallet__pocket-note">Penarikan diajukan otomatis oleh sistem sesuai pengaturan Platform. Pastikan rekening pencairan sudah diisi.</span>
                        <div class="ssb-wallet__pocket-reserved">
                            <span>Saldo mengendap</span>
                            <b x-data="countUp({{ (int) $summary['reserved'] }})" x-text="'Rp ' + new Intl.NumberFormat('id-ID').format(value)">{{ $rupiah($summary['reserved']) }}</b>
                        </div>
                        @if ($withdrawAction || $accountAction)
                            <div @class(['ssb-wallet__pocket-actions', 'is-account-only' => ! $withdrawAction])>
                                @if ($withdrawAction)
                                    <div class="ssb-wallet__pocket-action ssb-wallet__pocket-action--topup">
                                        <x-filament::actions :actions="[$withdrawAction]" />
                                    </div>
                                @endif
                                @if ($accountAction)
                                    <div class="ssb-wallet__pocket-action ssb-wallet__pocket-action--account">
                                        <x-filament::actions :actions="[$withdrawAction ? $accountAction : $accountAction->button()]" />
                                    </div>
                                @endif
                            </div>
                        @endif
                    </div>
                    <section class="ssb-wallet__account-face" :class="detailsOpen ? 'is-visible' : ''" :aria-hidden="(! detailsOpen).toString()" :inert="! detailsOpen" aria-label="Rekening pencairan SSB">
                        <div class="ssb-wallet__account-details" x-show="selectedAccount" x-cloak>
                            <p x-text="selectedAccount?.is_default ? 'Rekening utama' : 'Rekening Anda'">{{ $selectedPayoutAccount ? ($selectedPayoutAccount['is_default'] ? 'Rekening utama' : 'Rekening Anda') : '' }}</p>
                            <dl>
                                <div><dt>Bank</dt><dd x-text="selectedAccount ? selectedAccount.bank_name : '-'">{{ $selectedPayoutAccount['bank_name'] ?? '-' }}</dd></div>
                                <div><dt>Nama pemilik</dt><dd x-text="selectedAccount ? selectedAccount.account_holder_name : '-'">{{ $selectedPayoutAccount['account_holder_name'] ?? '-' }}</dd></div>
                                <div><dt>No. rekening</dt><dd x-text="selectedAccount ? selectedAccount.account_number : '-'">{{ $selectedPayoutAccount['account_number'] ?? '-' }}</dd></div>
                            </dl>
                        </div>
                        <div class="ssb-wallet__account-empty" x-show="!selectedAccount" x-cloak>
                            <strong>Belum ada rekening pencairan</strong>
                            <span>Tambahkan rekening di menu Rekening Pencairan agar penarikan dapat diajukan.</span>
                        </div>
                    </section>
                </div>
            </div>

            <div class="ssb-wallet__quick-actions">
                <div class="ssb-wallet__quick-heading">
                    <span class="ssb-wallet__quick-icon"><x-filament::icon icon="heroicon-o-banknotes" /></span>
                    <span><strong>Ketentuan penarikan</strong><small>Diproses oleh Platform ke rekening pencairan</small></span>
                </div>
                <div class="ssb-wallet__quick-balance">
                    <span class="ssb-wallet__quick-balance-copy">
                        <small>Minimal penarikan</small>
                        <strong>{{ $rupiah($summary['minimum']) }}</strong>
                        <small>Saldo mengendap {{ $rupiah($summary['reserved']) }} tetap di dompet. Satu permintaan aktif dalam satu waktu.</small>
                    </span>
                </div>
            </div>

            <div class="ssb-wallet__monthly-note">
                <x-filament::icon icon="heroicon-o-arrow-down-tray" />
                <span><strong>Dana masuk bulan ini</strong><b x-data="countUp({{ (int) $summary['incoming_this_month'] }})" x-text="'Rp ' + new Intl.NumberFormat('id-ID').format(value)">{{ $rupiah($summary['incoming_this_month']) }}</b></span>
            </div>
        </aside>
    </div>
</div>
