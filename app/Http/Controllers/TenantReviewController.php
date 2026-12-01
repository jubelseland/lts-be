<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Services\TenantReviewService;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class TenantReviewController extends Controller
{
    public function store(Request $request, TenantReviewService $reviewService, string $tenantIdentifier): RedirectResponse
    {
        $tenantQuery = Tenant::query()->where('status', 'active');
        if ($request->routeIs('tenant-portal.*')) {
            $tenantQuery->where('subdomain', strtolower(trim($tenantIdentifier)));
        } else {
            $tenantQuery->where('slug', strtolower(trim($tenantIdentifier)));
        }

        $tenant = $tenantQuery->firstOrFail();

        $ipAddress = $request->ip();
        $ipFingerprint = $reviewService->fingerprint($ipAddress);

        if ($ipFingerprint === null) {
            throw ValidationException::withMessages([
                'comment' => 'Ulasan tidak dapat dikirim dari koneksi ini. Coba lagi nanti.',
            ]);
        }

        if ($reviewService->hasReviewed($tenant, $ipAddress)) {
            return $this->redirectToReviews($tenant)
                ->withErrors(['comment' => 'Anda sudah mengirim ulasan untuk akademi ini.']);
        }

        $request->merge([
            'name' => trim((string) $request->input('name', '')) ?: null,
            'comment' => trim((string) $request->input('comment', '')),
        ]);

        $validator = Validator::make($request->all(), [
            'name' => ['nullable', 'string', 'max:80'],
            'rating' => ['required', 'integer', 'between:1,5'],
            'comment' => ['required', 'string', 'min:5', 'max:1500'],
        ], [
            'name.max' => 'Nama maksimal 80 karakter.',
            'rating.required' => 'Pilih rating bintang terlebih dahulu.',
            'rating.between' => 'Rating harus antara 1 sampai 5 bintang.',
            'comment.required' => 'Tulis ulasan terlebih dahulu.',
            'comment.min' => 'Ulasan minimal 5 karakter.',
            'comment.max' => 'Ulasan maksimal 1.500 karakter.',
        ]);

        if ($validator->fails()) {
            return $this->redirectToReviews($tenant)
                ->withErrors($validator)
                ->withInput();
        }

        $validated = $validator->validated();

        try {
            $tenant->reviews()->create([
                'name' => $validated['name'] ?: null,
                'rating' => $validated['rating'],
                'comment' => trim($validated['comment']),
                'ip_fingerprint' => $ipFingerprint,
            ]);
        } catch (QueryException $exception) {
            if (! $reviewService->hasReviewed($tenant, $ipAddress)) {
                throw $exception;
            }

            return $this->redirectToReviews($tenant)
                ->withErrors(['comment' => 'Anda sudah mengirim ulasan untuk akademi ini.']);
        }

        return $this->redirectToReviews($tenant)
            ->with('review_submitted', true);
    }

    private function redirectToReviews(Tenant $tenant): RedirectResponse
    {
        $url = request()->routeIs('tenant-portal.*')
            ? route('tenant-portal.show', ['subdomain' => $tenant->subdomain])
            : route('ssb.detail', ['slug' => $tenant->slug]);

        return redirect()->to($url . '#ulasan');
    }
}
