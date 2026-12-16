<?php

use App\Enums\LetterType;
use Illuminate\Support\Facades\Route;
use Modules\Apartment\Http\Controllers\LetterController;
use Modules\Water\Http\Controllers\DetailController;
use Modules\Water\Http\Controllers\ProtocolController;
use Modules\Water\Http\Controllers\ProtocolStatusController;
use Modules\Water\Http\Controllers\ProtocolTypeController;
use Modules\Water\Http\Controllers\CardController;
use Modules\Water\Http\Controllers\FineController;
use Modules\Water\Http\Controllers\DefectController;
use Modules\Water\Http\Controllers\AccidentReportController;
use Modules\Water\Http\Controllers\OgohAppealController;
use Modules\Water\Http\Controllers\OgohReceiveController;


/**
 * Ogoh fuqaro chaqiradigan API (Basic auth, users.login; ruxsat: water.ogoh_integration.receive_logins)
 */
// OGOH (yangi integratsiya) vaqtincha o'chirilgan
// Route::group(['middleware' => ['basic']], function () {
//     Route::controller(OgohReceiveController::class)->prefix('ogoh/integration')->group(function () {
//         Route::post('/appeals', 'appeal');
//         Route::get('/ping', 'ping');
//     });
// });

Route::group(['middleware' => ['auth:api', 'check-role']], function () {

    /**
     * Ogoh fuqarodan kelgan murojaatlar (frontend)
     */
    // OGOH (yangi integratsiya) vaqtincha o'chirilgan
    // Route::controller(OgohAppealController::class)->prefix('ogoh')->group(function () {
    //     Route::get('/appeals/count', 'count');
    //     Route::get('/appeals/protocol/{protocolId}', 'byProtocol');
    //     Route::get('/appeals/monitoring/{monitoringId}', 'byMonitoring');
    //     Route::post('/appeals/{id}/message', 'message');
    //     Route::post('/callbacks/{id}/retry', 'retry');
    //     Route::get('/sphere-maps', 'sphereMaps');
    //     Route::post('/sphere-maps', 'sphereMapSave');
    //     Route::post('/sphere-maps/delete/{id}', 'sphereMapDelete');
    //     Route::get('/appeals/{id?}', 'index');
    // });

    Route::controller(ProtocolController::class)->prefix('protocol')->group(function () {
        Route::post('/attach', 'attach');
        Route::get('/report/{id?}', 'protocolReport');
        Route::get('/month', 'getMonth');
        Route::get('/count', 'count');
        Route::post('/reject', 'reject');
        Route::post('/create/first', 'createFirst');
        Route::post('/create/second/{id}', 'createSecond');
        Route::post('/create/third/{id}', 'createThird');
        Route::post('/confirm/defect', 'confirmDefect');
        Route::post('/confirm/result', 'confirmResult');
        Route::post('/reject/defect', 'rejectDefect');
        Route::post('/reject/result', 'rejectResult');
        Route::post('/status/change/{id}', 'statusChange');
        Route::get('/history/{id}', 'history');
        Route::get('/pdf/{id}', 'pdf');
        Route::get('/fine/{id}', 'fine');
        Route::get('/excel/{id}', 'excel');
        Route::post('/delete/{id}', 'delete');
        Route::post('/change', 'change');
        Route::get('/{id?}', 'index');
    });

    Route::controller(FineController::class)->prefix('fine')->group(function () {
        Route::get('/search', 'search');
        Route::post('/create', 'create');
    });

    Route::controller(ProtocolStatusController::class)->prefix('protocol-status')->group(function () {
        Route::get('/{id?}', 'index');
    });

    Route::controller(ProtocolTypeController::class)->prefix('protocol-type')->group(function () {
        Route::get('/{id?}', 'index');
    });

    Route::controller(DefectController::class)->prefix('defect')->group(function () {
        Route::get('/', 'index');
    });

    Route::controller(AccidentReportController::class)->prefix('accident-report')->group(function () {
        Route::get('/excel', 'excel');
    });

    Route::controller(DetailController::class)->prefix('detail')->group(function () {
        Route::get('sub-info', 'subInfo');
    });

    Route::controller(CardController::class)->prefix('card')->group(function () {
        Route::get('/{id?}', 'index');
        Route::post('/register', 'register');
        Route::post('/verify', 'verify');
        Route::post('/create', 'create');
        Route::post('/change', 'change');
    });

    Route::controller(LetterController::class)
        ->prefix('water/letter')
        ->middleware('letter.type:' . LetterType::WATER->value)
        ->group(function () {
            Route::post('/create', 'create');
            Route::post('/send/hybrid/{id}', 'sendHybrid');
            Route::get('/get/hybrid/{id}', 'getHybrid');
            Route::get('/get/receipt/{id}', 'getReceipt');
            Route::get('/count', 'count');
            Route::get('/{id?}', 'index');
        });

});
