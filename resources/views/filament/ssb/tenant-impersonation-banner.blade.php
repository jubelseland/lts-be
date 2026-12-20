@if (is_array($impersonation) && filled($impersonation['tenant_name'] ?? null) && $operator !== null)
    @php
        $operatorArea = $operator instanceof \App\Models\PlatformUser ? 'Platform' : 'LTS';
    @endphp

    <div class="ssb-tenant-impersonation" role="status">
        <div class="ssb-tenant-impersonation__copy">
            <strong>Akses Admin {{ $operatorArea }}</strong>
            <span>
                Anda mengelola dashboard {{ $impersonation['tenant_name'] }} sebagai {{ $operator->name }}.
            </span>
        </div>

        <form method="POST" action="{{ route('lts.impersonation.exit') }}">
            @csrf
            <button class="ssb-tenant-impersonation__exit" type="submit">
                Kembali ke {{ $operatorArea }}
            </button>
        </form>
    </div>
@endif
