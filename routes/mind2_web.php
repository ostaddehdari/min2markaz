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
Route::get('/sites/{slug}/p/{page}',[CentreSiteController::class,'page'])->where(['slug'=>'[a-z0-9-]+','page'=>'[a-z0-9-]+'])->name('mind2.site.page');
Route::get('/sites/{slug}/media/{media}',[\App\Http\Controllers\Mind2\BuilderController::class,'publicMedia'])->where(['slug'=>'[a-z0-9-]+','media'=>'[a-f0-9-]{36}'])->middleware('throttle:120,1')->name('mind2.site.media');
Route::middleware(['auth','password.changed','throttle:120,1'])->prefix('centres/{centre}/sites/{site}/builder')->where(['site'=>'[0-9]+'])->group(function(){
 $controller=\App\Http\Controllers\Mind2\BuilderController::class;
 Route::get('/',$controller.'@editor')->name('mind2.builder.editor');
 Route::get('/options',[\App\Http\Controllers\Mind2\DesignOptionsController::class,'show']);
 Route::put('/options',[\App\Http\Controllers\Mind2\DesignOptionsController::class,'update']);
 Route::get('/documents',$controller.'@index')->name('mind2.builder.index');
 Route::post('/documents',$controller.'@store')->name('mind2.builder.store');
 Route::get('/documents/{document}',$controller.'@show')->whereNumber('document');
 Route::put('/documents/{document}',$controller.'@update')->whereNumber('document');
 Route::post('/documents/{document}/publish',$controller.'@publish')->whereNumber('document');
 Route::post('/documents/{document}/restore',$controller.'@restore')->whereNumber('document');
 Route::delete('/documents/{document}',$controller.'@archive')->whereNumber('document');
 Route::post('/media',$controller.'@upload');
 Route::get('/media/{media}',$controller.'@privateMedia')->where('media','[a-f0-9-]{36}');
});

Route::prefix('sites/{slug}')->where(['slug'=>'[a-z0-9-]+'])->group(function(){
 $c=\App\Http\Controllers\Mind2\PublicPagesController::class;
 Route::get('/services',[$c,'page']);
 Route::get('/services/{topic}',[$c,'topicPage'])->whereNumber('topic');
 Route::get('/counselors',[$c,'page']);
 Route::get('/counselors/{counselor}',[$c,'counselorPage'])->whereNumber('counselor');
 Route::get('/book',[$c,'page'])->name('mind2.site.book');
 Route::get('/data/counselors',[$c,'counselors'])->middleware('throttle:60,1');
 Route::get('/data/counselors/{counselor}',[$c,'counselor'])->whereNumber('counselor')->middleware('throttle:60,1');
});
Route::prefix('sites/{slug}/booking')->where(['slug'=>'[a-z0-9-]+'])->middleware('throttle:30,1')->group(function(){
 $c=\App\Http\Controllers\Mind2\NativeBookingController::class;
 Route::get('/slots',[$c,'slots']);
 Route::middleware(['auth','password.changed'])->group(function()use($c){
  Route::post('/hold',[$c,'hold']);
  Route::post('/{booking}/checkout',[$c,'checkout'])->whereUuid('booking');
  Route::get('/{booking}/receipt',[$c,'receipt'])->whereUuid('booking');
 });
});
