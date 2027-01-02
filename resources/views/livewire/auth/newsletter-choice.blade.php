<?php

use App\Events\UserSubscribedToNewsletter;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;
use Thunk\Verbs\Facades\Verbs;

/** Google and Discord signups skip the signup form, so they get its mailing list question here. */
new #[Layout("components.layouts.auth")] class extends Component {
    public bool $subscribed_to_newsletter = true;

    public function save(): void
    {
        if ($this->subscribed_to_newsletter) {
            UserSubscribedToNewsletter::fire(user_id: auth()->id());

            Verbs::commit();
        }

        $this->redirectIntended(
            default: route("dashboard", absolute: false),
            navigate: true,
        );
    }
};
?>

<form wire:submit="save" class="mt-6 flex flex-col gap-6">
    <x-newsletter-checkbox wire:model="subscribed_to_newsletter" />

    <x-button type="submit" variant="primary" class="w-full">{{ __('Continue') }}</x-button>
</form>
