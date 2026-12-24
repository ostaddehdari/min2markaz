<?php
use App\Http\Controllers\Mind2\CentreSiteController;
use App\Http\Controllers\Mind2\SiteCredentialController;
use Illuminate\Support\Facades\Route;
Route::get('/sites/{slug}/session',[CentreSiteController::class,'session'])->where('slug','[a-z0-9-]+')->middleware('throttle:60,1')->name('mind2.site.session');
Route::get('/sites/{slug}',[CentreSiteController::class,'show'])->where('slug','[a-z0-9-]+')->name('mind2.site.show');
Route::get('/sites/{slug}/about',[CentreSiteController::class,'show'])->where('slug','[a-z0-9-]+')->name('mind2.site.about');
Route::middleware(['auth','password.changed','throttle:30,1'])->prefix('centres/{centre}/sites')->group(function () {
    Route::post('/',[CentreSiteController::class,'store'])->name('mind2.site.store');
    Route::put('/{site}',[CentreSiteController::class,'update'])->whereNumber('site')->name('mind2.site.update');
    Route::post('/{site}/domain',[SiteCredentialController::class,'start'])->whereNumber('site')->name('mind2.site.domain.start');
    Route::post('/{site}/domain/verify',[SiteCredentialController::class,'verify'])->whereNumber('site')->name('mind2.site.domain.verify');
    Route::post('/{site}/token',[SiteCredentialController::class,'issue'])->whereNumber('site')->name('mind2.site.token.issue');
    Route::delete('/{site}/token',[SiteCredentialController::class,'revoke'])->whereNumber('site')->name('mind2.site.token.revoke');
});
