<?php
use App\Http\Controllers\Voip\{AndroidVoipController,CallResultController,SmartApiController};
use Illuminate\Support\Facades\Route;

// Easy copy/paste addresses per DID: no API key or token in URL. Configure PBX IP allowlist per line.
Route::match(['GET','POST'],'voip/lines/{lineId}/smart-api',SmartApiController::class)
    ->whereNumber('lineId')->middleware('throttle:90,1')->name('voip.smart-api.line');
Route::post('voip/lines/{lineId}/event',CallResultController::class)
    ->whereNumber('lineId')->middleware('throttle:180,1')->name('voip.event.line');
// Device authentication is SEPARATE: SIP credentials must not be returned from public webhooks.
Route::get('voip/me/assignment',[AndroidVoipController::class,'assignment'])->middleware('throttle:90,1');
Route::post('voip/me/ready',[AndroidVoipController::class,'ready'])->middleware('throttle:90,1');
