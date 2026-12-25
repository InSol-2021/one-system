<?php

namespace App\Http\Controllers;

use App\Services\EmailChangeService;
use Illuminate\Http\Request;

class ConfirmEmailChangeController extends Controller
{
    /**
     * The link in the confirmation message. The route requires the user to be
     * signed in: whoever receives the message cannot confirm somebody else's
     * request by clicking it.
     */
    public function __invoke(Request $request, EmailChangeService $emailChange, string $token)
    {
        return redirect()->route('user.profile')->with($emailChange->confirm($request->user(), $token)
            ? ['message' => 'Your email address was changed.']
            : ['message' => 'This link is no longer valid. Please request the change again.', 'messageType' => 'error']);
    }
}
