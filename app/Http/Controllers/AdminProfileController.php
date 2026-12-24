<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\PasswordChangedMail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AdminProfileController extends Controller
{
    public function show(Request $request)
    {
        return view('admin.profile', ['admin' => $request->user()]);
    }

    public function update(Request $request)
    {
        $admin = $request->user();
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($admin->id)],
            'mobile' => 'nullable|string|max:20',
            'current_password' => 'required|current_password',
        ]);

        $admin->update([
            'name' => $data['name'],
            'email' => $data['email'],
            'mobile' => $data['mobile'] ?? null,
        ]);
        $this->audit($admin, 'admin.profile.updated');

        return redirect()->route('admin.profile')->with('status', 'Profile updated.');
    }

    public function updatePassword(Request $request)
    {
        $data = $request->validate([
            'current_password' => 'required|current_password',
            'password' => 'required|string|min:16|confirmed',
        ]);
        $admin = $request->user();
        $admin->forceFill([
            'password' => Hash::make($data['password']),
            'remember_token' => Str::random(60),
        ])->save();
        $request->session()->regenerate();
        $this->audit($admin, 'admin.password.changed');
        $admin->notify(new PasswordChangedMail);

        return redirect()->route('admin.profile')->with('status', 'Password updated.');
    }

    private function audit(User $admin, string $action): void
    {
        AuditLog::create([
            'actor_id' => $admin->id,
            'action' => $action,
            'subject_type' => User::class,
            'subject_id' => $admin->id,
        ]);
    }
}
