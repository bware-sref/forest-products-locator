<?php

namespace App\Filament\Concerns;

/**
 * For list pages whose resource shows a count badge in the sidebar: re-renders the sidebar after every Livewire
 * request on the page (an action, a filter, a table poll), so the badge doesn't go stale. Filament only refreshes
 * the sidebar itself on request.
 */
trait RefreshesSidebar
{
    public function rendered(): void
    {
        $this->dispatch('refresh-sidebar');
    }
}
