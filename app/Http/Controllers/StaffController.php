<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StaffController extends Controller
{
    public const ROLES = ['operations' => 'Operations', 'support_ndr' => 'Support / NDR', 'finance' => 'Finance', 'kyc_staff' => 'KYC'];

    public const PERMISSIONS = ['operations.view' => 'Operations view', 'operations.manage' => 'Operations manage', 'calculator.view' => 'Pincode/rate calculator', 'support.manage' => 'Support inbox', 'ndr.manage' => 'NDR/RTO management', 'finance.view' => 'Financial view', 'finance.manage' => 'Financial operations', 'kyc.manage' => 'KYC approval'];

    public function index()
    {
        $staff = User::whereIn('role', array_keys(self::ROLES))->latest()->paginate(20);
        $editing = request()->filled('edit')
            ? User::whereIn('role', array_keys(self::ROLES))->findOrFail(request('edit'))
            : null;

        return view('admin.staff', ['staff' => $staff, 'editing' => $editing, 'roles' => self::ROLES, 'permissions' => self::PERMISSIONS]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(
            ['name' => 'required|string|max:100', 'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')], 'mobile' => ['nullable', 'string', 'max:20', Rule::unique('users', 'mobile')->where(fn ($query) => $query->whereIn('role', array_keys(self::ROLES)))], 'role' => ['required', Rule::in(array_keys(self::ROLES))], 'permissions' => 'nullable|array', 'permissions.*' => [Rule::in(array_keys(self::PERMISSIONS))], 'password' => 'required|string|min:8|confirmed'],
            ['email.unique' => 'This email address is already registered with another account.', 'mobile.unique' => 'This mobile number is already registered with another account.']
        );

        try {
            User::create(['name' => $data['name'], 'email' => $data['email'], 'mobile' => $data['mobile'] ?? null, 'password' => Hash::make($data['password']), 'role' => $data['role'], 'status' => 'active', 'permissions' => array_values($data['permissions'] ?? [])]);
        } catch (QueryException $exception) {
            if ($exception->getCode() !== '23000') {
                throw $exception;
            }

            $message = $exception->getMessage();
            $errors = str_contains($message, 'mobile')
                ? ['mobile' => 'This mobile number is already registered with another account.']
                : (str_contains($message, 'email') ? ['email' => 'This email address is already registered with another account.'] : []);

            if ($errors) {
                throw ValidationException::withMessages($errors);
            }

            throw $exception;
        }

        return back()->with('status', 'Staff account created.');
    }

    public function update(Request $request, User $staff)
    {
        abort_unless($staff->isStaff(), 404);
        $data = $request->validate(['name' => 'required|string|max:100', 'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($staff->id)], 'mobile' => ['nullable', 'string', 'max:20', Rule::unique('users', 'mobile')->ignore($staff->id)->where(fn ($query) => $query->whereIn('role', array_keys(self::ROLES)))], 'role' => [Rule::in(array_keys(self::ROLES))], 'permissions' => 'nullable|array', 'permissions.*' => [Rule::in(array_keys(self::PERMISSIONS))]]);
        $staff->update(['name' => $data['name'], 'email' => $data['email'], 'mobile' => $data['mobile'] ?? null, 'role' => $data['role'], 'permissions' => array_values($data['permissions'] ?? [])]);

        return redirect()->route('admin.staff')->with('status', 'Staff account updated.');
    }

    public function toggle(User $staff)
    {
        abort_unless($staff->isStaff(), 404);
        $staff->update(['status' => $staff->status === 'active' ? 'suspended' : 'active']);

        return back()->with('status', 'Staff account status updated.');
    }

    public function resetPassword(Request $request, User $staff)
    {
        abort_unless($staff->isStaff(), 404);
        Password::sendResetLink(['email' => $staff->email]);

        return back()->with('status', 'Password reset link requested for the staff email.');
    }
}
