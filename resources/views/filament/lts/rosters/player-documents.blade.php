<div class="space-y-3">
    @forelse ($documents as $document)
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-gray-200 p-3 dark:border-gray-700">
            <div class="min-w-0">
                <p class="font-medium">{{ $document->type->getLabel() }}{{ $document->label ? ' · ' . $document->label : '' }}</p>
                <p class="break-all text-sm text-gray-600 dark:text-gray-300">{{ $document->original_name }}</p>
            </div>
            <a class="fi-btn fi-btn-size-sm fi-color-primary" href="{{ route('lts.player-documents.download', ['document' => $document]) }}">
                Unduh
            </a>
        </div>
    @empty
        <p class="text-sm text-gray-600 dark:text-gray-300">Belum ada dokumen pendukung untuk pemain ini.</p>
    @endforelse
</div>
