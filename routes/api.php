<?php

use App\Http\Controllers\AuthController;
use Illuminate\Support\Facades\Route;

/*
| Endpoints for the servers of client systems. They have no session: every
| request carries the client secret. The JSON endpoints for signed-in users
| are in web.php.
*/

Route::post('/sso/validate', [AuthController::class, 'validateSsoToken'])->middleware('ip.whitelist');
