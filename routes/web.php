<?php

use App\Http\Controllers\Auth\GoogleController;
use App\Http\Controllers\Auth\SessaoController;
use App\Http\Controllers\Fornecedor\AvisoPrivacidadeController;
use App\Http\Controllers\Fornecedor\EmpresaController;
use App\Http\Controllers\Fornecedor\EnvioController;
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

    Route::prefix('fornecedor')->name('fornecedor.')->group(function () {
        // 1º passo: aviso de privacidade (H3).
        Route::get('/privacidade', [AvisoPrivacidadeController::class, 'show'])->name('privacidade.show');
        Route::post('/privacidade', [AvisoPrivacidadeController::class, 'aceitar'])->name('privacidade.aceitar');

        Route::middleware('aviso-privacidade')->group(function () {
            // 2º passo: dados da empresa.
            Route::get('/empresa/nova', [EmpresaController::class, 'create'])->name('empresa.create');
            Route::post('/empresa/nova', [EmpresaController::class, 'store'])->name('empresa.store');

            // Demais telas: exigem a empresa preenchida.
            Route::middleware('empresa')->group(function () {
                Route::view('/', 'fornecedor.inicio')->name('inicio');
                Route::get('/empresa', [EmpresaController::class, 'edit'])->name('empresa.edit');
                Route::put('/empresa', [EmpresaController::class, 'update'])->name('empresa.update');

                // Envios de faturamento (T3).
                Route::get('/envios', [EnvioController::class, 'index'])->name('envios.index');
                Route::get('/envios/novo', [EnvioController::class, 'create'])->name('envios.create');
                Route::get('/envios/{submission}', [EnvioController::class, 'show'])
                    ->can('view', 'submission')
                    ->name('envios.show');
                Route::get('/envios/{submission}/arquivos/{file}', [EnvioController::class, 'download'])
                    ->scopeBindings()
                    ->can('view', 'submission')
                    ->can('download', 'file')
                    ->middleware('throttle:60,1')
                    ->name('envios.arquivos.download');
            });
        });
    });
});
