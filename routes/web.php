<?php

use Illuminate\Support\Facades\Route;

Route::get('/', [\App\Http\Controllers\HomeController::class, 'index'])->name('home');
Route::get('/privacy-and-policy', [\Modules\HelpAndPolicy\Http\Controllers\LegalTermController::class,'privacyAndPolicy'])->name('privacy-and-policy');
