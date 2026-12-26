@php($g = $guardian ?? null)

<label for="first_name">First name</label>
<input id="first_name" name="first_name" value="{{ old('first_name', $g?->first_name) }}" required>

<label for="middle_name">Father's name (middle, optional)</label>
<input id="middle_name" name="middle_name" value="{{ old('middle_name', $g?->middle_name) }}">

<label for="last_name">Grandfather's name (last)</label>
<input id="last_name" name="last_name" value="{{ old('last_name', $g?->last_name) }}" required>

<label for="phone">Phone number</label>
<input id="phone" name="phone" value="{{ old('phone', $g?->phone) }}" required>

<label for="alternative_phone">Other phone number (optional)</label>
<input id="alternative_phone" name="alternative_phone" value="{{ old('alternative_phone', $g?->alternative_phone) }}">

<label for="email">Email (optional)</label>
<input id="email" name="email" type="email" value="{{ old('email', $g?->email) }}">

<label for="occupation">Occupation (optional)</label>
<input id="occupation" name="occupation" value="{{ old('occupation', $g?->occupation) }}">

<label for="address">Address (optional)</label>
<input id="address" name="address" value="{{ old('address', $g?->address) }}">

@unless ($g)
    <label class="check">
        <input type="checkbox" name="confirm_new" value="1" @checked(old('confirm_new'))>
        This is a different person (only needed if the phone number matches another guardian)
    </label>
@endunless