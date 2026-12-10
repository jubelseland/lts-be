@props(['sponsors'])

@if ($sponsors->isNotEmpty())
    <section class="bg-[#F8FAFC]/80 py-14 sm:py-16" aria-labelledby="sponsors-heading">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <div class="text-center">
                <p class="text-sm font-bold uppercase tracking-widest text-[#C91D2E]">Bersama membangun sepak bola</p>
                <h2 id="sponsors-heading" class="mt-2 text-2xl font-extrabold tracking-tight text-[#172033] sm:text-3xl">Mitra Liga TopSkor</h2>
            </div>
            <ul class="mt-8 flex flex-wrap items-center justify-center gap-4 sm:gap-6">
                @foreach ($sponsors as $sponsor)
                    @php
                        $logoUrl = $sponsor->getFirstMediaUrl('logo');
                        $websiteUrl = app(\App\Support\CmsPublicUrl::class)->safeHref($sponsor->website_url);
                    @endphp
                    <li class="flex min-h-24 min-w-36 items-center justify-center rounded-2xl border border-slate-200/80 bg-white p-4 shadow-xs sm:min-w-44">
                        @if ($websiteUrl)
                            <a href="{{ $websiteUrl }}" target="_blank" rel="noopener noreferrer" class="flex min-h-11 items-center justify-center focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#293B91]" aria-label="Kunjungi website {{ $sponsor->name }} (buka tab baru)">
                                <img src="{{ $logoUrl }}" alt="{{ $sponsor->alt_text ?: $sponsor->name }}" width="240" height="100" loading="lazy" class="max-h-14 max-w-36 object-contain sm:max-w-40">
                            </a>
                        @else
                            <img src="{{ $logoUrl }}" alt="{{ $sponsor->alt_text ?: $sponsor->name }}" width="240" height="100" loading="lazy" class="max-h-14 max-w-36 object-contain sm:max-w-40">
                        @endif
                    </li>
                @endforeach
            </ul>
        </div>
    </section>
@endif
