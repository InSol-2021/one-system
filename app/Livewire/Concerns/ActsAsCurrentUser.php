<?php

namespace App\Livewire\Concerns;

use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * For components that change the signed-in user's own data.
 *
 * Always take the user from the session, never from component state: state
 * belongs to whoever loaded the page, which on a shared computer may have been
 * somebody else.
 */
trait ActsAsCurrentUser
{
    /** Livewire calls this on every request of a component. */
    public function bootActsAsCurrentUser(): void
    {
        $this->currentUser();
    }

    protected function currentUser(): User
    {
        return Auth::user() ?? abort(401);
    }
}
