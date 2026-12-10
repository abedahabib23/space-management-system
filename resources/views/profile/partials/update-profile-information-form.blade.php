<x-card :title="__('Profile Information')" icon="user" id="profile-information-heading">
    <p class="text-sm text-pine/65">
        {{ __("Update your account's profile information and email address.") }}
    </p>

    <form id="send-verification" method="post" action="{{ route('verification.send') }}">
        @csrf
    </form>

    <form method="post" action="{{ route('profile.update') }}" enctype="multipart/form-data" class="mt-6 space-y-6">
        @csrf
        @method('patch')

        <div>
            <label for="photo" class="ui-meta-label"><x-icon name="image" class="h-4 w-4" />{{ __('Photo') }}</label>
            <div class="mt-3 flex flex-col gap-4 rounded-lg border border-rule/70 bg-paper/50 p-4 sm:flex-row sm:items-center sm:gap-5">
                <x-user-avatar :user="$user" size="h-24 w-24 text-3xl" class="ring-4 ring-white" />
                <div class="min-w-0 flex-1">
                    <input id="photo" name="photo" type="file" accept="image/jpeg,image/png,image/webp"
                        class="block w-full text-sm text-pine/80 file:me-3 file:h-9 file:cursor-pointer file:rounded-md file:border-0 file:bg-pine file:px-3.5 file:text-sm file:font-semibold file:text-white hover:file:bg-pine-soft focus:outline-hidden focus-visible:ring-2 focus-visible:ring-pine" />
                    <p class="mt-2 text-[13px] text-pine/60">{{ __('JPG, PNG or WebP, up to 2 MB.') }}</p>

                    @if ($user->photo_path !== null)
                        <label for="remove_photo" class="mt-3 inline-flex items-center gap-2 text-sm text-pine/80">
                            <input id="remove_photo" name="remove_photo" type="checkbox" value="1" class="size-4 rounded-sm border-rule text-red-700 focus:ring-red-700">
                            <x-icon name="trash" class="h-4 w-4 text-red-700/80" />
                            {{ __('Remove photo') }}
                        </label>
                    @endif
                </div>
            </div>
            <x-input-error class="mt-2" :messages="$errors->get('photo')" />
        </div>

        <div>
            <label for="name" class="ui-label">{{ __('Name') }}</label>
            <div class="relative">
                <x-icon name="user" class="pointer-events-none absolute start-3 top-1/2 mt-[3px] h-[18px] w-[18px] -translate-y-1/2 text-pine/40" />
                <input id="name" name="name" type="text" class="ui-input ps-10" value="{{ old('name', $user->name) }}" required autofocus autocomplete="name">
            </div>
            <x-input-error class="mt-2" :messages="$errors->get('name')" />
        </div>

        <div>
            <label for="email" class="ui-label">{{ __('Email') }}</label>
            <div class="relative" dir="ltr">
                <x-icon name="mail" class="pointer-events-none absolute start-3 top-1/2 mt-[3px] h-[18px] w-[18px] -translate-y-1/2 text-pine/40" />
                <input id="email" name="email" type="email" class="ui-input ps-10" value="{{ old('email', $user->email) }}" required autocomplete="username" dir="ltr">
            </div>
            <x-input-error class="mt-2" :messages="$errors->get('email')" />

            @if ($user instanceof \Illuminate\Contracts\Auth\MustVerifyEmail && ! $user->hasVerifiedEmail())
                <div>
                    <p class="mt-2 text-sm text-pine/80">
                        {{ __('Your email address is unverified.') }}

                        <button form="send-verification" class="ui-link">
                            {{ __('Click here to re-send the verification email.') }}
                        </button>
                    </p>

                    @if (session('status') === 'verification-link-sent')
                        <x-auth-session-status class="mt-2" :status="__('A new verification link has been sent to your email address.')" />
                    @endif
                </div>
            @endif
        </div>

        <div class="flex flex-wrap items-center gap-4 border-t border-rule/70 pt-5">
            <button type="submit" class="ui-button">
                <x-icon name="save" class="h-[18px] w-[18px]" />
                {{ __('Save') }}
            </button>

            @if (session('status') === 'profile-updated')
                <p
                    x-data="{ show: true }" role="status"
                    x-show="show"
                    x-transition
                    x-init="setTimeout(() => show = false, 2000)"
                    class="inline-flex items-center gap-1.5 text-sm font-semibold text-leaf"
                ><x-icon name="circle-check" class="h-4 w-4" />{{ __('Saved.') }}</p>
            @endif
        </div>
    </form>
</x-card>
