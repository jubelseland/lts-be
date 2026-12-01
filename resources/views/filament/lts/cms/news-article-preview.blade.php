<div class="overflow-hidden rounded-2xl border border-slate-200 bg-[#F7F9FC] text-[#172033] shadow-sm">
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 bg-white px-4 py-3 sm:px-6">
        <div>
            <p class="text-sm font-bold text-slate-900">Pratinjau artikel</p>
            <p class="text-xs text-slate-500">Tampilan perkiraan halaman berita publik</p>
        </div>
        <span class="rounded-full bg-amber-50 px-3 py-1 text-[11px] font-bold uppercase tracking-wide text-amber-800">Belum disimpan</span>
    </div>

    <div class="grid grid-cols-1 items-start gap-5 p-4 sm:p-6 lg:grid-cols-12 lg:gap-6">
        <article class="min-w-0 space-y-5 lg:col-span-8">
            <header class="space-y-3">
                <span class="inline-flex items-center gap-2 rounded-full border border-blue-200 bg-blue-50 px-3 py-1 text-xs font-bold text-[#293B91]">
                    <span class="size-1.5 rounded-full bg-[#293B91]"></span>{{ $category }}
                </span>
                <h2 class="text-balance text-2xl font-extrabold leading-tight tracking-tight text-[#172033] sm:text-3xl">{{ $title }}</h2>
                @if (filled($excerpt))
                    <p class="text-sm leading-relaxed text-slate-600 sm:text-base">{{ $excerpt }}</p>
                @else
                    <p class="text-sm italic text-slate-400">Ringkasan akan tampil di sini.</p>
                @endif
                <div class="flex flex-wrap items-center gap-3 border-y border-slate-200 py-3">
                    @if ($authorAvatarUrl)
                        <img src="{{ $authorAvatarUrl }}" alt="" width="40" height="40" class="size-10 rounded-full object-cover">
                    @else
                        <span class="flex size-10 items-center justify-center rounded-full bg-[#293B91]/10 text-sm font-bold text-[#293B91]" aria-hidden="true">{{ mb_strtoupper(mb_substr($authorName, 0, 1)) }}</span>
                    @endif
                    <div>
                        <p class="text-sm font-bold">{{ $authorName }}</p>
                        <p class="text-xs text-slate-500">{{ $authorRole }}</p>
                    </div>
                    <span class="ml-auto text-right text-xs text-slate-500">
                        @if (filled($publishedAt))
                            {{ \Illuminate\Support\Carbon::parse($publishedAt)->locale('id')->translatedFormat('d F Y') }}
                        @else
                            Jadwal terbit belum diatur
                        @endif
                        · waktu baca otomatis
                    </span>
                </div>
            </header>

            <figure>
                @if ($heroUrl)
                    <img src="{{ $heroUrl }}" alt="{{ $heroAltText }}" class="aspect-[16/9] w-full rounded-2xl border border-slate-200 bg-slate-100 object-cover shadow-sm">
                @else
                    <div class="flex aspect-[16/9] w-full items-center justify-center rounded-2xl border border-dashed border-slate-300 bg-slate-100 px-4 text-center text-sm text-slate-500">Pilih gambar utama untuk melihat pratinjau di sini</div>
                @endif
                @if (filled($heroCaption))
                    <figcaption class="mt-2 text-xs italic text-slate-500">{{ $heroCaption }}</figcaption>
                @endif
            </figure>

            @if (collect($stats)->contains(fn (mixed $stat): bool => is_array($stat) && filled($stat['value'] ?? null) && filled($stat['label'] ?? null)))
                <section class="grid grid-cols-2 gap-2 rounded-2xl border border-slate-200 bg-white p-3 sm:grid-cols-4" aria-label="Sorotan artikel">
                    @foreach ($stats as $stat)
                        @if (is_array($stat) && filled($stat['value'] ?? null) && filled($stat['label'] ?? null))
                            <div class="rounded-xl bg-slate-50 p-3 text-center">
                                <p class="text-sm font-extrabold text-[#293B91]">{{ $stat['value'] }}</p>
                                <p class="mt-1 text-[10px] font-semibold uppercase tracking-wide text-slate-500">{{ $stat['label'] }}</p>
                            </div>
                        @endif
                    @endforeach
                </section>
            @endif

            @if (collect($keyTakeaways)->filter()->isNotEmpty())
                <section class="rounded-2xl border border-[#293B91]/20 bg-white p-4">
                    <h3 class="mb-3 font-extrabold">Poin Utama Artikel</h3>
                    <ul class="space-y-2 text-sm leading-relaxed text-slate-700">
                        @foreach ($keyTakeaways as $point)
                            @if (filled($point))<li class="flex gap-2"><span class="font-bold text-[#293B91]">✓</span><span>{{ $point }}</span></li>@endif
                        @endforeach
                    </ul>
                </section>
            @endif

            @forelse ($sections as $section)
                <section class="border-t border-slate-200 pt-4">
                    <h3 class="mb-3 flex items-start gap-2 text-lg font-extrabold leading-tight sm:text-xl"><span class="mt-2 size-2 shrink-0 rounded-full bg-[#C91D2E]"></span>{{ $section['heading'] }}</h3>
                    <div class="cms-rich-content text-sm leading-7 text-slate-700 sm:text-base [&_p]:mb-3 [&_img]:my-3 [&_img]:h-auto [&_img]:max-w-full">{{ $section['body'] }}</div>
                    @if (filled($section['quote_text'] ?? null))
                        <blockquote class="mt-4 rounded-r-xl border-l-4 border-[#293B91] bg-white p-4 italic text-slate-800">“{{ $section['quote_text'] }}”
                            @if (filled($section['quote_author'] ?? null))<cite class="mt-2 block text-xs font-bold uppercase tracking-wide text-slate-500 not-italic">— {{ $section['quote_author'] }}</cite>@endif
                        </blockquote>
                    @endif
                </section>
            @empty
                <p class="rounded-xl border border-dashed border-slate-300 bg-white p-4 text-sm text-slate-500">Tambahkan bagian artikel untuk melihat isi dan daftar isi.</p>
            @endforelse

            @if (collect($tags)->filter()->isNotEmpty())
                <div class="flex flex-wrap gap-2 border-t border-slate-200 pt-4">
                    @foreach ($tags as $tag)
                        @if (filled($tag))<span class="rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-xs font-semibold text-slate-700">#{{ ltrim($tag, '#') }}</span>@endif
                    @endforeach
                </div>
            @endif
        </article>

        <aside class="space-y-4 lg:sticky lg:top-4 lg:col-span-4">
            <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                <h3 class="mb-3 border-b border-slate-100 pb-3 text-xs font-extrabold uppercase tracking-wider">Daftar isi artikel</h3>
                @if ($sections !== [])
                    <nav class="space-y-2" aria-label="Pratinjau daftar isi">
                        @foreach ($sections as $section)
                            <p class="border-l-2 border-[#293B91] pl-3 text-xs leading-relaxed text-slate-600">{{ $section['heading'] }}</p>
                        @endforeach
                    </nav>
                @else
                    <p class="text-xs text-slate-400">Judul bagian akan muncul di sini.</p>
                @endif
            </section>
            <section class="rounded-2xl bg-gradient-to-br from-[#293B91] to-[#151D45] p-4 text-white">
                <p class="mb-2 text-[10px] font-bold uppercase tracking-wider text-white/70">Ekosistem Liga TopSkor</p>
                <h3 class="font-extrabold">Daftarkan Akademi SSB Anda</h3>
                <p class="mt-2 text-xs leading-relaxed text-white/80">Kartu ajakan ini tampil di halaman berita publik.</p>
            </section>
        </aside>
    </div>
</div>
