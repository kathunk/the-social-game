<?php

use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;
use App\Events\UserCreated;
use App\Events\UserSubscribedToNewsletter;
use App\Events\UserUnsubscribedFromNewsletter;
use Thunk\Verbs\Facades\Verbs;

new #[Layout("components.layouts.auth")] class extends Component {
    public string $name = "";
    public string $email = "";
    public string $password = "";
    public bool $subscribed_to_newsletter = true;

    public ?string $game = null;

    public function mount(): void
    {
        $this->game = request()->query("game");
    }

    /**
     * Handle an incoming registration request.
     */
    public function register(): void
    {
        $validated = $this->validate([
            "name" => ["required", "string", "max:255"],
            "email" => [
                "required",
                "string",
                "lowercase",
                "email",
                "max:255",
                "unique:" . User::class,
            ],
            "password" => ["required", "string", Rules\Password::defaults()],
        ]);

        $user_id = UserCreated::fire(
            name: $validated["name"],
            email: $validated["email"],
            encrypted_password: bcrypt($validated["password"]),
        )->user_id;

        Verbs::commit();

        $user = User::find($user_id);

        event(new Registered($user));

        Auth::login($user);

        $this->subscribed_to_newsletter
            ? UserSubscribedToNewsletter::fire(user_id: $user->id)
            : UserUnsubscribedFromNewsletter::fire(user_id: $user->id);

        if ($this->game) {
            $this->redirect(
                route(
                    "pre-game-lobby",
                    ["game" => $this->game],
                    absolute: false,
                ),
                navigate: true,
            );
        } else {
            $this->redirectIntended(
                default: route("dashboard", absolute: false),
                navigate: true,
            );
        }
    }
};
?>

<div class="flex flex-col gap-6">
    <x-auth-header :title="__('Create an account')" />

    <!-- Session Status -->
    <x-auth-session-status class="text-center" :status="session('status')" />

    <!-- Social Auth Errors -->
    <x-social-auth-errors />

    <x-social-login-buttons />

    <form wire:submit="register" class="flex flex-col gap-6">
        <!-- Name -->
        <flux:input
            wire:model="name"
            :label="__('Name')"
            type="text"
            required
            autocomplete="name"
        />

        <!-- Email Address -->
        <flux:input
            wire:model="email"
            :label="__('Email address')"
            type="email"
            required
            autocomplete="email"
            placeholder="email@example.com"
        />

        <!-- Password -->
        <flux:input
            wire:model="password"
            :label="__('Password')"
            type="password"
            required
            autocomplete="new-password"
            :placeholder="__('Password')"
            viewable
        />

        <div class="flex items-center justify-between">
            <x-newsletter-checkbox wire:model="subscribed_to_newsletter" />
        </div>

        <div class="flex items-center justify-end">
            <x-button type="submit" variant="primary" class="w-full">
                {{ __('Create account') }}
            </x-button>
        </div>
    </form>

    <div class="space-x-1 rtl:space-x-reverse text-center text-sm text-zinc-600 dark:text-zinc-400">
        {{ __('Already have an account?') }}
        <flux:link :href="route('login', array_filter(['game' => $game]))" wire:navigate>{{ __('Log in') }}</flux:link>
    </div>
</div>
