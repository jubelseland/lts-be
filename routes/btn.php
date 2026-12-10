<?php

use App\Http\Controllers\BtnInboundInquiryController;
use App\Http\Controllers\BtnInboundPaymentController;
use Illuminate\Support\Facades\Route;

Route::middleware('api')->group(function (): void {
    Route::post('/snap/v1/transfer-va/inquiry', BtnInboundInquiryController::class)->name('btn.inbound.inquiry');
    Route::post('/snap/v1/transfer-va/payment', BtnInboundPaymentController::class)->name('btn.inbound.payment');
});
