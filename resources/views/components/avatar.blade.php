@props(['employee', 'class' => ''])
<span class="av {{ $class }}" style="{{ $employee->avatarStyle() }}">{{ $employee->initials() }}</span>
