<?php

use App\Http\Controllers\Auth\GoogleController;
use App\Http\Controllers\Auth\SessaoController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'home')->name('home');

/*
| Área do fornecedor: login só com Google Workspace. Não há rotas de senha,
| cadastro nem reset (o painel admin, com e-mail e senha, é outra área).
*/
Route::middleware('guest')->group(function () {
    Route::get('/login', [SessaoController::class, 'create'])->name('login');

    Route::middleware('throttle:login-google')->group(function () {
        Route::get('/auth/google/redirect', [GoogleController::class, 'redirect'])->name('auth.google.redirect');
        Route::get('/auth/google/callback', [GoogleController::class, 'callback'])->name('auth.google.callback');
    });
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [SessaoController::class, 'destroy'])->name('logout');

    Route::view('/fornecedor', 'fornecedor.inicio')->name('fornecedor.inicio');
});
