@php($s = $student ?? null)

<label for="admission_number">Admission number</label>
<input id="admission_number" name="admission_number" value="{{ old('admission_number', $s?->admission_number) }}" required>

<label for="first_name">First name</label>
<input id="first_name" name="first_name" value="{{ old('first_name', $s?->first_name) }}" required>

<label for="middle_name">Father's name (middle, optional)</label>
<input id="middle_name" name="middle_name" value="{{ old('middle_name', $s?->middle_name) }}">

<label for="last_name">Grandfather's name (last)</label>
<input id="last_name" name="last_name" value="{{ old('last_name', $s?->last_name) }}" required>

<label for="gender">Gender</label>
<select id="gender" name="gender">
    <option value="">Not set</option>
    <option value="male" @selected(old('gender', $s?->gender) === 'male')>Male</option>
    <option value="female" @selected(old('gender', $s?->gender) === 'female')>Female</option>
</select>

<label for="date_of_birth">Date of birth</label>
<input id="date_of_birth" name="date_of_birth" type="date" value="{{ old('date_of_birth', $s?->date_of_birth?->toDateString()) }}">

<label for="nationality">Nationality</label>
<input id="nationality" name="nationality" value="{{ old('nationality', $s?->nationality ?? 'Ethiopian') }}">

<label for="address">Address</label>
<input id="address" name="address" value="{{ old('address', $s?->address) }}">

<label for="admission_date">Admission date</label>
<input id="admission_date" name="admission_date" type="date" value="{{ old('admission_date', $s?->admission_date?->toDateString()) }}">

@if ($s)
    <label for="status">Status</label>
    <select id="status" name="status">
        @foreach ($statuses as $option)
            <option value="{{ $option }}" @selected(old('status', $s->status) === $option)>{{ ucfirst($option) }}</option>
        @endforeach
    </select>
    <small>Transferred, graduated or withdrawn closes the enrollment and ends the student's access.</small>
@endif

<label class="check">
    <input type="checkbox" name="confirm_duplicate" value="1" @checked(old('confirm_duplicate'))>
    This is a different student (only needed if the name and birth date match another student)
</label>