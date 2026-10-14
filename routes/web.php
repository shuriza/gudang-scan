<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::livewire('/login', 'login')->name('login');

Route::post('/logout', function () {
    Auth::logout();
    request()->session()->invalidate();
    request()->session()->regenerateToken();

    return redirect()->route('login');
})->middleware('auth')->name('logout');

Route::middleware('auth')->group(function () {
    Route::livewire('/', 'dashboard')->name('dashboard');
    Route::livewire('/scan', 'scan')->name('scan');
    Route::livewire('/products', 'products')->name('products');
    Route::livewire('/products/{product}', 'product-detail')->name('products.show');
    Route::livewire('/history', 'history')->name('history');
    Route::livewire('/locations', 'locations')->name('locations');
    Route::livewire('/suppliers', 'suppliers')->name('suppliers');
    Route::livewire('/documents', 'documents')->name('documents');
    Route::livewire('/opnames', 'opnames')->name('opnames');
    Route::livewire('/reports', 'reports')->name('reports');
    Route::livewire('/alerts', 'alerts')->name('alerts');
    Route::livewire('/settings', 'settings')->middleware('admin')->name('settings');
});
