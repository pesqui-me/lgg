<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

Route::middleware('admin')->get('/admin', fn () => view('admin.home'))->name('admin.home');
