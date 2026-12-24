<?php
use App\Http\Controllers\Mind2\SiteApiController;
use Illuminate\Support\Facades\Route;
Route::prefix('v1/mind2/sites/{slug}')->where(['slug'=>'[a-z0-9-]+'])->middleware('throttle:60,1')->group(function(){
    Route::get('/catalog',[SiteApiController::class,'catalog'])->name('mind2.api.catalog');
    Route::get('/connection',[SiteApiController::class,'connection'])->name('mind2.api.connection');
});
