<?php

namespace App\Livewire;

use Illuminate\Support\Facades\Gate;
use Livewire\Component;

abstract class AdminComponent extends Component
{
    /**
     * Re-authorise every Livewire request, not just the first page load.
     */
    public function boot(): void
    {
        Gate::authorize('access-admin');
    }
}
