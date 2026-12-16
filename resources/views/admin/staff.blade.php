@extends('layouts.app')
@section('title','Manage staff')
@section('content')
@php
    $isEditing = $editing !== null;
    $selectedPermissions = old('permissions', $editing?->permissions ?? []);
@endphp

<h1 class="mb-5 text-2xl font-bold">Manage staff</h1>

<form class="card mb-5 grid gap-4 sm:grid-cols-2" method="post" action="{{ $isEditing ? route('admin.staff.update', $editing) : route('admin.staff.store') }}">
    @csrf
    @if($isEditing) @method('PATCH') @endif
    <div class="flex items-center justify-between sm:col-span-2">
        <h2 class="font-semibold">{{ $isEditing ? 'Edit staff account' : 'Create staff account' }}</h2>
        @if($isEditing)<a class="text-sm text-blue-700" href="{{ route('admin.staff') }}">Cancel editing</a>@endif
    </div>
    <label>Name<input class="field" name="name" value="{{ old('name', $editing?->name) }}" required>@error('name')<span class="text-sm text-red-700">{{ $message }}</span>@enderror</label>
    <label>Email<input class="field" type="email" name="email" value="{{ old('email', $editing?->email) }}" required>@error('email')<span class="text-sm text-red-700">{{ $message }}</span>@enderror</label>
    <label>Mobile<input class="field" name="mobile" value="{{ old('mobile', $editing?->mobile) }}">@error('mobile')<span class="text-sm text-red-700">{{ $message }}</span>@enderror</label>
    <label>Role<select class="field" name="role" required>@foreach($roles as $key=>$label)<option value="{{ $key }}" @selected(old('role', $editing?->role ?? 'operations') === $key)>{{ $label }}</option>@endforeach</select>@error('role')<span class="text-sm text-red-700">{{ $message }}</span>@enderror</label>
    @unless($isEditing)
        <x-password name="password" label="Temporary password" :new="true" :minlength="8"/>
        <x-password name="password_confirmation" label="Confirm password" :new="true" :minlength="8"/>
    @endunless
    <fieldset class="sm:col-span-2"><legend class="font-semibold">Permissions</legend><div class="grid gap-2 sm:grid-cols-3">@foreach($permissions as $key=>$label)<label class="flex items-center gap-2"><input type="checkbox" name="permissions[]" value="{{ $key }}" @checked(in_array($key, $selectedPermissions, true))>{{ $label }}</label>@endforeach</div>@error('permissions')<span class="text-sm text-red-700">{{ $message }}</span>@enderror</fieldset>
    <button class="btn sm:col-span-2">{{ $isEditing ? 'Save changes' : 'Create staff' }}</button>
</form>

<div class="card overflow-x-auto p-0"><table class="w-full"><thead><tr>@foreach(['Staff','Role','Status','Permissions','Actions'] as $h)<th class="th">{{ $h }}</th>@endforeach</tr></thead><tbody>@forelse($staff as $member)<tr class="border-t"><td class="td">#{{ $member->id }} · {{ $member->name }}<br><span class="text-slate-500">{{ $member->email }}</span></td><td class="td">{{ $roles[$member->role] ?? $member->role }}</td><td class="td"><x-status :value="$member->status"/></td><td class="td text-xs">{{ implode(', ', $member->permissions ?? []) }}</td><td class="td"><a class="text-blue-700" href="{{ route('admin.staff', ['edit' => $member->id]) }}">Edit profile & permissions</a><form class="mt-2" method="post" action="{{ route('admin.staff.toggle',$member) }}">@csrf @method('PATCH')<button class="text-blue-700">{{ $member->status==='active'?'Deactivate':'Activate' }}</button></form><form class="mt-2" method="post" action="{{ route('admin.staff.reset',$member) }}">@csrf<button class="text-blue-700">Send password reset</button></form></td></tr>@empty<tr><td class="td" colspan="5"><x-empty-state>No staff accounts.</x-empty-state></td></tr>@endforelse</tbody></table></div>{{ $staff->links() }}
@endsection
