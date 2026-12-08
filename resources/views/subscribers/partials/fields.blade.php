{{-- Shared fields for the add and edit forms. $subscriber is null when adding. --}}
<div>
    <label for="full_name" class="ui-label">{{ __('Full name') }}</label>
    <input id="full_name" name="full_name" type="text" class="ui-input" value="{{ old('full_name', $subscriber?->full_name) }}" required autofocus autocomplete="off" maxlength="255">
    <x-input-error class="mt-2 text-red-700!" :messages="$errors->get('full_name')" />
</div>

<div>
    <label for="phone" class="ui-label">{{ __('Phone') }}</label>
    <input id="phone" name="phone" type="tel" class="ui-input" value="{{ old('phone', $subscriber?->phone) }}" required autocomplete="off" dir="ltr" aria-describedby="phone-hint">
    <p id="phone-hint" class="mt-1.5 text-sm text-pine/60">{{ __('Spaces, dashes and brackets are removed when saved. Each phone number can belong to one subscriber only.') }}</p>
    <x-input-error class="mt-2 text-red-700!" :messages="$errors->get('phone')" />
</div>

<div>
    <label for="email" class="ui-label">{{ __('Email') }} <span class="font-normal text-pine/60">{{ __('(optional)') }}</span></label>
    <input id="email" name="email" type="email" class="ui-input" value="{{ old('email', $subscriber?->email) }}" autocomplete="off" maxlength="255" dir="ltr">
    <x-input-error class="mt-2 text-red-700!" :messages="$errors->get('email')" />
</div>

<div>
    <label for="notes" class="ui-label">{{ __('Notes') }} <span class="font-normal text-pine/60">{{ __('(optional)') }}</span></label>
    <textarea id="notes" name="notes" rows="4" maxlength="2000" class="ui-textarea">{{ old('notes', $subscriber?->notes) }}</textarea>
    <x-input-error class="mt-2 text-red-700!" :messages="$errors->get('notes')" />
</div>
