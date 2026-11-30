@extends('layouts.account')

@section('title', 'Settings | TrustVerifySMS')

@section('content')
<div class="space-y-6">
    <div>
        <h1 class="text-3xl font-extrabold text-brand-navy">Settings</h1>
        <p class="mt-1 text-brand-muted">Manage your profile, password and account security.</p>
    </div>

    <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
        <livewire:profile.update-profile-information-form />
    </div>

    <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
        <livewire:profile.update-password-form />
    </div>

    <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
        <livewire:profile.delete-user-form />
    </div>
</div>
@endsection
