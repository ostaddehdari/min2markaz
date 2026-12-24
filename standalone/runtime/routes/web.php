<?php
use App\Http\Controllers\RuntimeController as R;
use Illuminate\Support\Facades\Route;
Route::get('/install',[R::class,'install']);Route::post('/install',[R::class,'connect'])->middleware('throttle:5,1');
Route::get('/connection',[R::class,'rotate']);Route::post('/connection',[R::class,'connect'])->middleware('throttle:5,1');
Route::get('/health',[R::class,'health']);Route::get('/catalog',[R::class,'catalog']);Route::get('/session',[R::class,'session']);
Route::get('/auth/start',[R::class,'login'])->middleware('throttle:10,1');Route::get('/auth/callback',[R::class,'callback'])->middleware('throttle:10,1');Route::post('/auth/logout',[R::class,'logout']);
Route::get('/media/{id}',[R::class,'media'])->whereUuid('id');
Route::match(['get','post'],'/{path}',[R::class,'proxy'])->where('path','(?:data/.*|booking/.*|account/(?:data|profile|intake|message|appointments/.*|receipt/.*|tests/[^/]+/.*|reports/[^/]+/.*)|shop/(?:checkout|orders(?:/.*)?))')->middleware('throttle:60,1');
Route::get('/{page?}',[R::class,'page'])->where('page','(?:about|p/[a-z0-9-]+|services(?:/[^/]+)?|counselors(?:/[^/]+)?|book|shop(?:/[^/]+)?|account(?:/(?:tests|reports)/[^/]+)?)?');
