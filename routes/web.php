<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return response()->json(['app' => config('app.name'), 'status' => 'ok']);
});

// Documentacion de la API (Scalar + OpenAPI de Scramble): solo en entorno local.
// En otros entornos la ruta no existe (404) y Scramble tampoco sirve el spec.
if (app()->environment('local')) {
    Route::get('/docs', function () {
        return view('docs.scalar');
    })->name('docs.scalar');
}
