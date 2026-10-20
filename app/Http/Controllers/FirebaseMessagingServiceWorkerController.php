<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;

final class FirebaseMessagingServiceWorkerController extends Controller
{
    public function __invoke(): Response
    {
        return response()
            ->view('firebase-messaging-sw', [
                'firebase' => config('services.firebase.web'),
            ])
            ->header('Content-Type', 'application/javascript; charset=UTF-8')
            ->header('Cache-Control', 'no-cache, no-store, must-revalidate');
    }
}
