<?php

namespace App\Livewire\Concerns;

use Illuminate\Support\Facades\Auth;

trait AuthorizesAdmin
{
    /**
     * Livewire calls this on every request of a component, not only when the
     * page loads. A page that is still open stops working as soon as its user
     * signs out, is deactivated or is no longer an admin.
     */
    public function bootAuthorizesAdmin(): void
    {
        $this->authorizeAdmin();
    }

    /** Abort with 403 unless the signed-in user is an active admin. */
    protected function authorizeAdmin(): void
    {
        abort_unless((bool) Auth::user()?->isAdmin(), 403);
    }
}
