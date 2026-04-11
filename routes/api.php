<?php

use App\Http\Controllers\ApiAuthController;
use App\Http\Controllers\ApiController;
use App\Http\Controllers\BluetoothDeviceController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\EventController;
use App\Http\Controllers\MandatoryController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\EmailVerificationNotificationController;


Route::post('email/verification-notification', [EmailVerificationNotificationController::class, 'store'])
    ->middleware('throttle:6,1')
    ->name('verification.send');

Route::post('/login',[ApiAuthController::class,'login']);
Route::post('/register',[ApiAuthController::class,'register']);

Route::middleware('auth:sanctum')->group(function () {

    Route::delete('/logout',[ApiAuthController::class,'logout']);
    Route::delete('/logout/all',[ApiAuthController::class,'logoutFromEverywhere']);

    Route::get('/user', function (Request $request) {return $request->user();});
    Route::get('/user/mandatory', [ApiController::class,'getMandatory']);
    Route::get('/user/mandatory/events', [ApiController::class,'getMandatoryEvents']);
    Route::get('/user/mandatory/catalogs', [ApiController::class,'getActiveMandatoryCatalogs']);
    Route::get('/resources',[ApiController::class,'getUserResources']);

    Route::get('/events',[EventController::class,'index']);
    Route::post('/events/create',[EventController::class,'store']);
    Route::get('/events/{id}',[EventController::class,'show']);
    Route::post('/events/{id}',[EventController::class,'update']);
    Route::delete('/events/{id}',[EventController::class,'destroy']);

    Route::get('/events/{event_id}/catalogs',[CatalogController::class,'index']);
    Route::post('/events/{event_id}/catalogs/create',[CatalogController::class,'store']);
    Route::get('/events/{event_id}/catalogs/{catalog_id}',[CatalogController::class,'show']);
    Route::post('/events/{event_id}/catalogs/{catalog_id}',[CatalogController::class,'update']);
    Route::delete('/events/{id}/catalogs/{catalog_id}',[CatalogController::class,'destroy']);
    Route::post('/events/{event_id}/catalogs/{catalog_id}/extend',[CatalogController::class,'addMinutes']);
    Route::post('/events/{event_id}/catalogs/{catalog_id}/addUserViaEmail',[CatalogController::class,'addUserViaEmail']);
    Route::post('/events/{event_id}/catalogs/{catalog_id}/addUserViaIdentifier',[CatalogController::class,'addUserViaIdentifier']);

    Route::get('/bluetoothDevices',[BluetoothDeviceController::class,'index']);
    Route::post('/bluetoothDevices',[BluetoothDeviceController::class,'store']);
    Route::get('/bluetoothDevices/{id}',[BluetoothDeviceController::class,'show']);
    Route::post('/bluetoothDevices/{id}',[BluetoothDeviceController::class,'update']);
    Route::delete('/bluetoothDevices/{id}',[BluetoothDeviceController::class,'destroy']);

    Route::get('/events/{event_id}/mandatory',[MandatoryController::class,'index']);
    Route::post('/events/{event_id}/mandatory/email',[MandatoryController::class,'store']);
    Route::post('/events/{event_id}/mandatory/identifier',[MandatoryController::class,'storeWithIdentifier']);
    Route::delete('/events/{event_id}/mandatory',[MandatoryController::class,'destroy']);

    Route::post('/signup',[ApiController::class,"signUp"]);
    Route::post('/signup/bluetooth',[ApiController::class,"signUpWithBluetooth"]);

    //helper routes
    Route::get('/allActive/{code}',[ApiController::class,"allActive"]);
    Route::post('/distance',[ApiController::class,"distance"]);
    Route::get('/events/{event_id}/catalogs/{catalog_id}/tempURL',[CatalogController::class,"tempUrl"]);
    });

    Route::get('/device/{device_id}',[ApiController::class,"isDeviceUsedRN"]);
    Route::get('/cataloginfo/{device_id}',[ApiController::class,"catalogsDeviceInfo"]);
