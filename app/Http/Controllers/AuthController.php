<?php

namespace App\Http\Controllers;

use App\Http\Requests\RegisterAgentRequest;
use App\Models\AgentDocument;
use App\Models\AgentProfile;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\Wallet;
use App\Notifications\PasswordChangedMail;
use App\Notifications\WelcomeMail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use RuntimeException;

class AuthController extends Controller
{
    public function loginForm()
    {
        return view('auth.login', ['adminAccess' => request()->routeIs('admin.login')]);
    }

    public function login(Request $request)
    {
        $data = $request->validate(['email' => 'required|email', 'password' => 'required|string']);
        $adminAccess = $request->routeIs('admin.login.store');
        $data[] = fn ($query) => $adminAccess
            ? $query->whereIn('role', ['super_admin', 'operations', 'support_ndr', 'finance', 'kyc_staff'])->where('status', 'active')
            : $query->where('role', 'agent');
        try {
            $authenticated = Auth::attempt($data, $request->boolean('remember'));
        } catch (RuntimeException $exception) {
            if (! str_starts_with($exception->getMessage(), 'This password does not use the ')) {
                throw $exception;
            }

            $authenticated = false;
        }
        if (! $authenticated) {
            return back()->withErrors(['email' => 'Invalid credentials. Use Forgot password to set a new password if needed.'])->onlyInput('email');
        }
        $request->session()->regenerate();

        $user = auth()->user();
        $destination = $user->role === 'super_admin' ? route('admin.dashboard') : ($user->hasPermission('calculator.view') ? route('admin.calculator') : ($user->hasPermission('support.manage') ? route('admin.support') : ($user->hasPermission('ndr.manage') ? route('admin.ndr') : route('agent.status'))));

        return redirect($user->role === 'super_admin' || $user->isStaff() ? $destination : ($user->isActiveAgent() ? route('agent.dashboard') : route('agent.status')));
    }

    public function logout(Request $request)
    {
        $loginRoute = $request->user()->role === 'agent' ? 'login' : 'admin.login';
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route($loginRoute);
    }

    public function registerForm()
    {
        return view('auth.register');
    }

    public function register(RegisterAgentRequest $request)
    {
        $data = $request->validated();
        DB::transaction(function () use ($request, $data) {
            $user = User::create(['name' => $data['name'], 'email' => $data['email'], 'mobile' => $data['mobile'], 'password' => $data['password'], 'role' => 'agent', 'status' => 'pending']);
            AgentProfile::create(['user_id' => $user->id, 'shop_name' => $data['shop_name'], 'shop_address' => $data['shop_address'], 'city' => $data['city'], 'state' => $data['state'], 'pincode' => $data['pincode']]);
            $locations = app(\App\Services\Courier\PickupLocationService::class);
            $locations->ensure($user, $locations->delhivery());
            Wallet::create(['user_id' => $user->id]);
            foreach (['identity_proof', 'address_proof', 'shop_photograph'] as $type) {
                $file = $request->file($type);
                AgentDocument::create(['user_id' => $user->id, 'type' => $type, 'path' => $file->store('kyc/'.$user->id, 'local'), 'original_name' => $file->getClientOriginalName()]);
            }
            AuditLog::create(['actor_id' => $user->id, 'action' => 'agent.registered', 'subject_type' => User::class, 'subject_id' => $user->id]);
            DB::afterCommit(fn () => $user->notify(new WelcomeMail));
        });

        return redirect()->route('login')->with('status', 'Registration successful. Welcome to ZUPOMNI! Your account is pending KYC approval.');
    }

    public function forgotForm()
    {
        return view('auth.forgot', ['adminAccess' => request()->boolean('admin')]);
    }

    public function forgot(Request $request)
    {
        $request->validate(['email' => 'required|email']);
        Password::sendResetLink($request->only('email'));

        return back()->with('status', 'If this email address has an account, a password reset link has been sent.');
    }

    public function resetForm(Request $request, string $token)
    {
        $user = User::where('email', $request->query('email'))->first();

        return view('auth.reset', ['token' => $token, 'loginUrl' => $user?->loginUrl() ?? route('login')]);
    }

    public function reset(Request $request)
    {
        $request->validate(['token' => 'required', 'email' => 'required|email', 'password' => 'required|min:12|confirmed']);
        $status = Password::reset($request->only('email', 'password', 'password_confirmation', 'token'), function (User $user, string $password) {
            $user->forceFill(['password' => Hash::make($password), 'remember_token' => Str::random(60)])->save();
            $user->notify(new PasswordChangedMail);
        });

        $user = $status === Password::PASSWORD_RESET ? User::where('email', $request->email)->first() : null;
        return $user ? redirect($user->loginUrl())->with('status', __('passwords.reset')) : back()->withErrors(['email' => __($status)]);
    }
}
