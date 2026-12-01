@extends('layouts.marketing')

@section('meta_title', $metaTitle)
@section('meta_description', $metaDescription ?? '')
@section('canonical_url', $canonicalUrl)
@if ($isPreview ?? false)
    @section('meta_robots', 'noindex,nofollow')
@endif

@section('content')
    <x-marketing.header />
    <main id="main-content" class="min-h-screen bg-[#F8FAFC] pb-20 pt-28 text-[#172033] sm:pt-32">
        <article class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            @if ($isPreview ?? false)
                <div class="mb-6 rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm font-semibold text-amber-950" role="status">
                    Pratinjau CMS. Halaman ini hanya dapat dibuka oleh tim LTS; draf tidak tampil untuk publik.
                </div>
            @endif
            <nav class="mb-7 text-sm font-medium text-slate-500" aria-label="Breadcrumb">
                <a href="{{ route('home') }}" class="hover:text-[#293B91]">Beranda</a>
                <span aria-hidden="true"> / </span>
                <span class="text-slate-700" aria-current="page">{{ $page->title }}</span>
            </nav>
            <header class="mx-auto max-w-3xl">
                <h1 class="text-balance text-3xl font-extrabold leading-tight tracking-tight text-[#172033] sm:text-4xl md:text-5xl">{{ $page->title }}</h1>
                @if ($page->excerpt)
                    <p class="mt-5 text-lg leading-relaxed text-slate-600">{{ $page->excerpt }}</p>
                @endif
            </header>
            <div class="cms-rich-content mx-auto mt-9 max-w-3xl break-words text-base leading-8 text-slate-700 sm:mt-12 sm:text-lg [&_blockquote]:my-6 [&_blockquote]:border-l-4 [&_blockquote]:border-[#293B91] [&_blockquote]:pl-5 [&_h2]:mb-4 [&_h2]:mt-10 [&_h2]:text-2xl [&_h2]:font-extrabold [&_h2]:leading-tight [&_h2]:text-[#172033] [&_h3]:mb-3 [&_h3]:mt-8 [&_h3]:text-xl [&_h3]:font-bold [&_h3]:text-[#172033] [&_li]:ml-6 [&_li]:list-disc [&_ol_li]:list-decimal [&_p]:mb-5 [&_ul]:mb-5 [&_ol]:mb-5 [&_a]:font-semibold [&_a]:text-[#293B91] [&_a]:underline [&_img]:my-6 [&_img]:h-auto [&_img]:max-w-full">
                {{ $contentHtml }}
            </div>
        </article>
    </main>
    <x-marketing.footer />
@endsection
