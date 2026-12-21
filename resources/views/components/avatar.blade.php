@props(['employee', 'class' => ''])
@if ($employee->photo_path)
    <img src="{{ route('people.photo', $employee->code) }}" class="av {{ $class }}" style="object-fit:cover;padding:0" alt="{{ $employee->name }}">
@else
    <span class="av {{ $class }}" style="{{ $employee->avatarStyle() }}">{{ $employee->initials() }}</span>
@endif
