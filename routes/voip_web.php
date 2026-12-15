<?php
use App\Http\Controllers\Voip\VoipCentreController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth','password.changed'])->group(function(){
    Route::post('/centres/{centre}/voip/lines',[VoipCentreController::class,'line'])
        ->middleware('throttle:sensitive')->name('voip.lines.save');
    Route::post('/centres/{centre}/voip/accounts',[VoipCentreController::class,'sipAccount'])
        ->middleware('throttle:sensitive')->name('voip.accounts.store');
    Route::patch('/centres/{centre}/voip/accounts/{accountId}/state',[VoipCentreController::class,'accountState'])
        ->middleware('throttle:sensitive')->name('voip.accounts.state');
    Route::post('/centres/{centre}/voip/device-tokens',[VoipCentreController::class,'issueDevice'])
        ->middleware('throttle:sensitive')->name('voip.devices.issue');
    Route::delete('/centres/{centre}/voip/device-tokens/{tokenId}',[VoipCentreController::class,'revokeDevice'])
        ->middleware('throttle:sensitive')->name('voip.devices.revoke');
    Route::post('/centres/{centre}/voip/shifts',[VoipCentreController::class,'shift'])
        ->middleware('throttle:sensitive')->name('voip.shifts.save');
    Route::post('/centres/{centre}/voip/shifts/sync',[VoipCentreController::class,'syncRoster'])
        ->middleware('throttle:sensitive')->name('voip.shifts.sync');
    Route::post('/centres/{centre}/voip/scripts',[VoipCentreController::class,'script'])
        ->middleware('throttle:sensitive')->name('voip.scripts.store');
});
