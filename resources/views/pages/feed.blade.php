<?php

use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Feed')] class extends Component
{
    //
};
?>

<div>
    <x-coming-soon
        title="Feed"
        body="Posts, replies and anonymous voices will show up here. Nothing to read yet."
    />
</div>
