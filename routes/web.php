<?php

use Illuminate\Support\Facades\Route;

Route::get('/', fn () => response()->json([
    'app' => 'rastro-residuos',
    'docs' => 'Veja o README.md para os endpoints da API em /api',
]));
