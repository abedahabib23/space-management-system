{{-- Shared fields for the add and edit forms. $subscriber is null when adding.
     The phone and email boxes are left-to-right in both languages, so their icon sits on the left. --}}
<div>
    <label for="full_name" class="ui-label">{{ __('Full name') }}</label>
    <input id="full_name" name="full_name" type="text" class="ui-input" value="{{ old('full_name', $subscriber?->full_name) }}" required autofocus autocomplete="off" maxlength="255">
    <x-input-error class="mt-2" :messages="$errors->get('full_name')" />
</div>

<div>
    <label for="phone" class="ui-label">{{ __('Phone') }}</label>
    <div class="relative" dir="ltr">
        <x-icon name="phone" class="pointer-events-none absolute start-3 top-1/2 mt-[3px] h-[18px] w-[18px] -translate-y-1/2 text-pine/40" />
        <input id="phone" name="phone" type="tel" class="ui-input ps-10" value="{{ old('phone', $subscriber?->phone) }}" required autocomplete="off" dir="ltr" aria-describedby="phone-hint">
    </div>
    <p id="phone-hint" class="mt-1.5 text-sm text-pine/60">{{ __('Spaces, dashes and brackets are removed when saved. Each phone number can belong to one subscriber only.') }}</p>
    <x-input-error class="mt-2" :messages="$errors->get('phone')" />
</div>

<div>
    <label for="email" class="ui-label">{{ __('Email') }} <span class="font-normal text-pine/60">{{ __('(optional)') }}</span></label>
    <div class="relative" dir="ltr">
        <x-icon name="mail" class="pointer-events-none absolute start-3 top-1/2 mt-[3px] h-[18px] w-[18px] -translate-y-1/2 text-pine/40" />
        <input id="email" name="email" type="email" class="ui-input ps-10" value="{{ old('email', $subscriber?->email) }}" autocomplete="off" maxlength="255" dir="ltr">
    </div>
    <x-input-error class="mt-2" :messages="$errors->get('email')" />
</div>

<div>
    <label for="notes" class="ui-label">{{ __('Notes') }} <span class="font-normal text-pine/60">{{ __('(optional)') }}</span></label>
    <textarea id="notes" name="notes" rows="4" maxlength="2000" class="ui-textarea">{{ old('notes', $subscriber?->notes) }}</textarea>
    <x-input-error class="mt-2" :messages="$errors->get('notes')" />
</div>
