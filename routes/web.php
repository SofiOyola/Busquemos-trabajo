<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\VacancyController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('welcome');
})->name('home');

Route::middleware(['auth'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::get('vacantes', [VacancyController::class, 'index'])->name('vacancies.index');
    Route::get('vacantes/{vacancy}', [VacancyController::class, 'show'])->name('vacancies.show');
    Route::put('vacantes/{vacancy}/notas', [VacancyController::class, 'updateGrades'])->name('vacancies.grades');
    Route::put('vacantes/{vacancy}/descripcion', [VacancyController::class, 'updateDescription'])->name('vacancies.description');
    Route::post('buscar-ahora', [VacancyController::class, 'searchNow'])->middleware('throttle:3,60')->name('search.now');
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
