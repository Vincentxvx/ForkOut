<?php

use App\Http\Controllers\AuthController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;


Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/daily-calorie', [App\Http\Controllers\HomepageController::class, 'dailyCalorie']);
    Route::get('/daily-macros', [App\Http\Controllers\HomepageController::class, 'dailyMacros']);
    Route::get('/daily-meals', [App\Http\Controllers\HomepageController::class, 'dailyMeals']);
    Route::get('/load-exercises', [App\Http\Controllers\HomepageController::class, 'loadExcercises']);
    Route::get('/search-recipes', [App\Http\Controllers\HomepageController::class, 'searchRecipes']);
    Route::post('/log-meal', [App\Http\Controllers\HomepageController::class, 'addMeal']);
    Route::post('/log-set', [App\Http\Controllers\HomepageController::class, 'addSet']);
    Route::post('/log-exercise', [App\Http\Controllers\HomepageController::class, 'logExercise']);
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/user', function (Request $request) {
        return $request->user();
    });

    
});