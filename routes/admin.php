<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ConversionController;
use App\Http\Controllers\ReferenceConfigController;
use App\Http\Controllers\CommandEntryController;
use App\Http\Controllers\ConfigBuilderController;
use App\Http\Controllers\DashboardController;

/*
|--------------------------------------------------------------------------
| Rutas principales — NetConverter
|--------------------------------------------------------------------------
*/

Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
Route::get('/',[ConversionController::class, 'index'])->name('home');
Route::post('/convert',[ConversionController::class, 'convert'])->middleware('throttle:convert')->name('convert');
Route::post('/convert/clean',[ConversionController::class, 'clean'])->name('convert.clean');
Route::get('/provider-status',[ConversionController::class, 'providerStatus'])->name('provider.status');
Route::get('/history', [ConversionController::class, 'historyIndex'])->name('history.index');
Route::get('/history/{conversion}',[ConversionController::class, 'show'])->name('history.show');
Route::get('/history/{conversion}/detail', [ConversionController::class, 'detail'])->name('history.detail');
Route::patch('/history/{conversion}/validate', [ConversionController::class, 'toggleValidation'])->name('conversions.toggle-validation');
Route::patch('/history/{conversion}/update-result', [ConversionController::class, 'updateResult'])->name('conversions.update-result');
Route::post('/history/{conversion}/re-audit',  [ConversionController::class, 'reAudit'])->name('conversions.re-audit');
Route::post('/set-provider', [ConversionController::class, 'setProvider'])->name('provider.set');

// Biblioteca de referencias RAG
Route::resource('reference', ReferenceConfigController::class);
Route::patch('/reference/{reference}/toggle-active', [ReferenceConfigController::class, 'toggleActive'])->name('reference.toggle-active');

// Config Builder — Generación de configuraciones desde cero
Route::get('/config-builder',                                    [ConfigBuilderController::class, 'index'])->name('config-builder.index');
Route::get('/config-builder/create',                             [ConfigBuilderController::class, 'create'])->name('config-builder.create');
Route::post('/config-builder',                                   [ConfigBuilderController::class, 'store'])->name('config-builder.store');
Route::get('/config-builder/{generatedConfig}',                  [ConfigBuilderController::class, 'show'])->name('config-builder.show');
Route::patch('/config-builder/{generatedConfig}/update-result',  [ConfigBuilderController::class, 'updateResult'])->name('config-builder.update-result');
Route::post('/config-builder/{generatedConfig}/re-audit',        [ConfigBuilderController::class, 'reAudit'])->name('config-builder.re-audit');
Route::patch('/config-builder/{generatedConfig}/validate',       [ConfigBuilderController::class, 'toggleValidation'])->name('config-builder.validate');
Route::post('/config-builder/{generatedConfig}/save-reference',  [ConfigBuilderController::class, 'saveAsReference'])->name('config-builder.save-reference');

// Diccionario de comandos multivendor
Route::get('/command-dictionary', [CommandEntryController::class, 'index'])->name('command-dictionary.index');
Route::get('/command-dictionary/create', [CommandEntryController::class, 'create'])->name('command-dictionary.create');
Route::post('/command-dictionary', [CommandEntryController::class, 'store'])->name('command-dictionary.store');
Route::get('/command-dictionary/{commandEntry}/edit', [CommandEntryController::class, 'edit'])->name('command-dictionary.edit');
Route::put('/command-dictionary/{commandEntry}', [CommandEntryController::class, 'update'])->name('command-dictionary.update');
Route::delete('/command-dictionary/{commandEntry}', [CommandEntryController::class, 'destroy'])->name('command-dictionary.destroy');
Route::patch('/command-dictionary/{commandEntry}/toggle-active', [CommandEntryController::class, 'toggleActive'])->name('command-dictionary.toggle-active');



