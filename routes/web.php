<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    $file = base_path('VERSION');
    $version = is_file($file) ? trim((string) file_get_contents($file)) : 'dev';

    return view('welcome', ['version' => $version]);
})->name('home');

Route::middleware('admin')->get('/admin', fn () => view('admin.home'))->name('admin.home');
