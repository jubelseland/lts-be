@if ($widgets !== [])
    <div class="lts-table-summary-widgets space-y-4 border-b border-slate-200/80 bg-slate-50/70 p-4 sm:p-5 dark:border-white/10 dark:bg-white/[0.02]">
        <x-filament-widgets::widgets
            :widgets="$widgets"
            :columns="1"
            :data="$data"
        />
    </div>
@endif
