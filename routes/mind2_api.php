<?php
use App\Http\Controllers\Mind2\SiteApiController;
use Illuminate\Support\Facades\Route;
Route::prefix('v1/mind2/sites/{slug}')->where(['slug'=>'[a-z0-9-]+'])->middleware('throttle:60,1')->group(function(){
    Route::get('/catalog',[SiteApiController::class,'catalog'])->name('mind2.api.catalog');
    Route::get('/connection',[SiteApiController::class,'connection'])->name('mind2.api.connection');
});
Route::post('/v1/mind2/sites/{slug}/activate',[\App\Http\Controllers\Mind2\ExternalConnectionController::class,'activate'])->where('slug','[a-z0-9-]+')->middleware('throttle:10,1');
Route::prefix('v1/mind2/sites/{slug}/external')->where(['slug'=>'[a-z0-9-]+'])->middleware(['throttle:60,1',\App\Http\Middleware\Mind2ExternalRequest::class])->group(function(){
 $auth=\App\Http\Controllers\Mind2\ExternalAuthorizationController::class;
 $booking=\App\Http\Controllers\Mind2\NativeBookingController::class;
 $portal=\App\Http\Controllers\Mind2\PortalController::class;
 $tests=\App\Http\Controllers\Mind2\NativeAssessmentController::class;
 $shop=\App\Http\Controllers\Mind2\AssessmentShopController::class;
 $pages=\App\Http\Controllers\Mind2\PublicPagesController::class;
 Route::post('/auth/start',[$auth,'start']);Route::post('/auth/exchange',[$auth,'exchange']);Route::get('/session',[$auth,'session']);Route::post('/auth/logout',[$auth,'logout']);
 Route::get('/data/counselors',[$pages,'counselors']);Route::get('/data/counselors/{counselor}',[$pages,'counselor'])->whereNumber('counselor');
 Route::get('/data/shop',[$shop,'catalogue']);Route::get('/data/shop/{product}',[$shop,'product'])->whereUuid('product');Route::get('/booking/slots',[$booking,'slots']);
 Route::middleware(\App\Http\Middleware\Mind2ExternalRequest::class.':client')->group(function()use($portal,$booking,$tests,$shop){
  Route::post('/booking/hold',[$booking,'hold']);Route::post('/booking/{booking}/checkout',[$booking,'checkout'])->whereUuid('booking');Route::get('/booking/{booking}/receipt',[$booking,'receipt'])->whereUuid('booking');
  Route::get('/account/data',[$portal,'dashboard']);Route::post('/account/profile',[$portal,'profile']);Route::post('/account/intake',[$portal,'intake']);Route::post('/account/message',[$portal,'message']);
  Route::get('/account/appointments/{appointment}/slots',[$portal,'alternatives'])->whereUuid('appointment');Route::post('/account/appointments/{appointment}',[$portal,'change'])->whereUuid('appointment');
  Route::get('/account/receipt/{payment}',[$portal,'receipt'])->whereNumber('payment');
  Route::get('/account/tests/{assignment}/data',[$tests,'show'])->whereUuid('assignment');Route::get('/account/tests/{assignment}/link',[$tests,'link'])->whereUuid('assignment');
  Route::post('/account/tests/{assignment}/save',[$tests,'save'])->whereUuid('assignment');Route::post('/account/tests/{assignment}/submit',[$tests,'submit'])->whereUuid('assignment');Route::post('/account/tests/{assignment}/upload',[$tests,'upload'])->whereUuid('assignment');Route::get('/account/reports/{report}/data',[$tests,'report'])->whereUuid('report');
  Route::post('/shop/checkout',[$shop,'checkout']);Route::get('/shop/orders',[$shop,'orders']);Route::get('/shop/orders/{order}',[$shop,'receipt'])->whereUuid('order');
 });
});
