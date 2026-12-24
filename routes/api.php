<?php

use App\Http\Controllers\WordPressApiController;
use App\Http\Controllers\WordPressMarketplaceController;
use App\Http\Controllers\TelephoneBookingCatalogController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/centres/{centre}')->middleware(['throttle:300,1', 'wordpress.bridge','throttle:wordpress-bridge'])->group(function () {
    Route::get('/telephone/admin/identity', [\App\Http\Controllers\WordPressOperationsController::class,'identity']);
    Route::get('/telephone/admin/catalog', [\App\Http\Controllers\WordPressOperationsController::class,'catalog']);
    Route::get('/telephone/admin/bookings', [\App\Http\Controllers\WordPressOperationsController::class,'bookings']);
    Route::get('/telephone/admin/branches', [\App\Http\Controllers\WordPressOperationsController::class,'branches']);
    Route::post('/telephone/admin/branches', [\App\Http\Controllers\WordPressOperationsController::class,'createBranch'])->middleware('throttle:wordpress-write');
    Route::post('/telephone/admin/branches/{branch}', [\App\Http\Controllers\WordPressOperationsController::class,'updateBranch'])->middleware('throttle:wordpress-write');
    Route::get('/telephone/admin/integrations', [\App\Http\Controllers\WordPressOperationsController::class,'integrations']);
    Route::get('/telephone/branches', [TelephoneBookingCatalogController::class, 'branches']);
    Route::get('/telephone/categories', [TelephoneBookingCatalogController::class, 'categories']);
    Route::get('/telephone/counselors', [TelephoneBookingCatalogController::class, 'counselors']);
    Route::get('/telephone/availability', [TelephoneBookingCatalogController::class, 'availability']);
    Route::post('/telephone/holds', [WordPressMarketplaceController::class, 'telephoneHold'])->middleware('throttle:wordpress-write');
    Route::post('/telephone/holds/{intent}/cancel', [WordPressMarketplaceController::class, 'telephoneCancel'])->middleware('throttle:wordpress-write');
    Route::post('/telephone/checkout', [\App\Http\Controllers\TelephonePaymentController::class, 'checkout'])->middleware('throttle:wordpress-write');
    Route::get('/telephone/receipt', [\App\Http\Controllers\TelephonePaymentController::class, 'receipt']);
    Route::get('/telephone/portal', [\App\Http\Controllers\TelephoneStage03Controller::class, 'portal']);
    Route::post('/telephone/portal/{booking}/cancel', [\App\Http\Controllers\TelephoneStage03Controller::class, 'cancel'])->middleware('throttle:wordpress-write');
    Route::post('/telephone/portal/{booking}/reschedule', [\App\Http\Controllers\TelephoneStage03Controller::class, 'reschedule'])->middleware('throttle:wordpress-write');
    Route::post('/public-assessments/resolve', [\App\Http\Controllers\PublicAssessmentBridgeController::class, 'resolve'])->middleware('throttle:wordpress-write');
    Route::post('/public-assessments/save', [\App\Http\Controllers\PublicAssessmentBridgeController::class, 'save'])->middleware('throttle:wordpress-write');
    Route::post('/public-assessments/upload', [\App\Http\Controllers\PublicAssessmentBridgeController::class, 'upload'])->middleware('throttle:wordpress-write');
    Route::post('/public-assessments/submit', [\App\Http\Controllers\PublicAssessmentBridgeController::class, 'submit'])->middleware('throttle:wordpress-write');
    Route::get('/availability', [WordPressApiController::class, 'availability'])->name('api.wordpress.availability');
    Route::post('/appointments', [WordPressApiController::class, 'book'])->middleware('throttle:wordpress-write')->name('api.wordpress.book');
    Route::get('/portal/appointments', [WordPressApiController::class, 'portalAppointments'])->name('api.wordpress.portal.appointments');
    Route::post('/portal/appointments/{publicId}/cancel', [WordPressApiController::class, 'portalCancel'])->middleware('throttle:wordpress-write')->name('api.wordpress.portal.cancel');
    Route::post('/portal/appointments/{publicId}/reschedule', [WordPressApiController::class, 'portalReschedule'])->middleware('throttle:wordpress-write')->name('api.wordpress.portal.reschedule');
    Route::get('/portal/intake', [WordPressApiController::class, 'portalIntake'])->name('api.wordpress.portal.intake.show');
    Route::post('/portal/intake', [WordPressApiController::class, 'portalIntakeStore'])->middleware('throttle:wordpress-write')->name('api.wordpress.portal.intake.store');
    Route::get('/portal/credits', [WordPressApiController::class, 'portalCredits'])->name('api.wordpress.portal.credits');
    Route::post('/commerce/credits', [WordPressApiController::class, 'commerceGrantCredits'])->middleware('throttle:wordpress-write')->name('api.wordpress.commerce.credits');
    Route::get('/counselors', [WordPressMarketplaceController::class, 'counselors'])->name('api.wordpress.counselors');
    Route::get('/counselors/{slug}', [WordPressMarketplaceController::class, 'counselor'])->name('api.wordpress.counselor');
    Route::post('/commerce/assessments/free',[WordPressMarketplaceController::class,'startFree'])->middleware('throttle:wordpress-write');
    Route::get('/assessment-products',[WordPressMarketplaceController::class,'assessmentProducts']);
    Route::post('/commerce/assessment-bundles',[WordPressMarketplaceController::class,'grantBundle'])->middleware('throttle:wordpress-write');
    Route::post('/portal/assessments/claim',[WordPressMarketplaceController::class,'claim'])->middleware('throttle:wordpress-write');
    Route::get('/portal/assessment-reports/{delivery}',[WordPressMarketplaceController::class,'report']);
    Route::get('/assessment-catalog', [WordPressMarketplaceController::class, 'assessmentCatalog'])->name('api.wordpress.assessment-catalog');
    Route::post('/commerce/bookings', [WordPressMarketplaceController::class, 'createBookingIntent'])->middleware('throttle:wordpress-write')->name('api.wordpress.commerce.bookings.create');
    Route::post('/commerce/bookings/{intent}/confirm', [WordPressMarketplaceController::class, 'confirmBooking'])->middleware('throttle:wordpress-write')->name('api.wordpress.commerce.bookings.confirm');
    Route::post('/commerce/bookings/{intent}/cancel', [WordPressMarketplaceController::class, 'cancelBooking'])->middleware('throttle:wordpress-write')->name('api.wordpress.commerce.bookings.cancel');
    Route::post('/commerce/assessments', [WordPressMarketplaceController::class, 'grantAssessment'])->middleware('throttle:wordpress-write')->name('api.wordpress.commerce.assessments.grant');
    Route::get('/portal/assessments', [WordPressMarketplaceController::class, 'portalAssessments'])->name('api.wordpress.portal.assessments');
    Route::get('/portal/assessments/{assignment}', [WordPressMarketplaceController::class, 'portalAssessment'])->name('api.wordpress.portal.assessments.show');
    Route::post('/portal/assessments/{assignment}/upload', [WordPressMarketplaceController::class,'uploadAssessment'])->middleware('throttle:wordpress-write')->name('api.wordpress.portal.assessments.upload');
    Route::post('/portal/assessments/{assignment}/save', [WordPressMarketplaceController::class, 'saveAssessment'])->middleware('throttle:wordpress-write')->name('api.wordpress.portal.assessments.save');
    Route::post('/portal/assessments/{assignment}/submit', [WordPressMarketplaceController::class, 'submitAssessment'])->middleware('throttle:wordpress-write')->name('api.wordpress.portal.assessments.submit');
});

require __DIR__.'/voip_api.php';


require __DIR__.'/mind2_api.php';
