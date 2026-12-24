@php($t = $teacher ?? null)

<label for="employee_number">Employee number</label>
<input id="employee_number" name="employee_number" value="{{ old('employee_number', $t?->employee_number) }}" required>

<label for="first_name">First name</label>
<input id="first_name" name="first_name" value="{{ old('first_name', $t?->first_name) }}" required>

<label for="middle_name">Father's name (middle, optional)</label>
<input id="middle_name" name="middle_name" value="{{ old('middle_name', $t?->middle_name) }}">

<label for="last_name">Grandfather's name (last)</label>
<input id="last_name" name="last_name" value="{{ old('last_name', $t?->last_name) }}" required>

<label for="gender">Gender</label>
<select id="gender" name="gender">
    <option value="">Not set</option>
    <option value="male" @selected(old('gender', $t?->gender) === 'male')>Male</option>
    <option value="female" @selected(old('gender', $t?->gender) === 'female')>Female</option>
</select>

<label for="date_of_birth">Date of birth</label>
<input id="date_of_birth" name="date_of_birth" type="date" value="{{ old('date_of_birth', $t?->date_of_birth?->toDateString()) }}">

<label for="phone">Phone</label>
<input id="phone" name="phone" value="{{ old('phone', $t?->phone) }}">

<label for="email">Email</label>
<input id="email" name="email" type="email" value="{{ old('email', $t?->email) }}">

<label for="address">Address</label>
<input id="address" name="address" value="{{ old('address', $t?->address) }}">

<label for="qualification">Qualification</label>
<input id="qualification" name="qualification" value="{{ old('qualification', $t?->qualification) }}">

<label for="specialization">Specialization</label>
<input id="specialization" name="specialization" value="{{ old('specialization', $t?->specialization) }}">

<label for="employment_date">Employment date</label>
<input id="employment_date" name="employment_date" type="date" value="{{ old('employment_date', $t?->employment_date?->toDateString()) }}">

@if ($t)
    <label for="employment_status">Employment status</label>
    <select id="employment_status" name="employment_status">
        @foreach ($statuses as $option)
            <option value="{{ $option }}" @selected(old('employment_status', $t->employment_status) === $option)>
                {{ ucfirst(str_replace('_', ' ', $option)) }}
            </option>
        @endforeach
    </select>
    <small>Resigned or terminated closes the teacher's assignments, clears homeroom roles and removes teacher access.</small>
@endif