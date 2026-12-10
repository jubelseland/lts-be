@if (is_array($impersonation) && filled($impersonation['tenant_name'] ?? null) && $operator instanceof \App\Models\LtsUser)
    <div class="ssb-tenant-impersonation" role="status">
        <div class="ssb-tenant-impersonation__copy">
            <strong>Akses Admin LTS</strong>
            <span>
                Anda mengelola dashboard {{ $impersonation['tenant_name'] }} sebagai {{ $operator->name }}.
            </span>
        </div>

        <form method="POST" action="{{ route('lts.impersonation.exit') }}">
            @csrf
            <button class="ssb-tenant-impersonation__exit" type="submit">
                Kembali ke LTS
            </button>
        </form>
    </div>
@endif
