<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public function login(LoginRequest $request)
    {
        $data = $request->validated();

        if (Auth::attempt($data)) {
            $request->session()->regenerate();
        
            return redirect()->intended('dashboard');
        }

        return back()->withErrors([
            'error' => 'Invalid credentials',
        ]);
    }

    public function store(RegisterRequest $request)
    {
        $data = $request->validated();

        if(User::where('email', $data['email'])->exists()) {
            return back()->withErrors([
                'error' => 'An error occurred while creating your account. Please try again.',
            ]);
        }

        $user = User::create($data);

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->intended('dashboard');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
