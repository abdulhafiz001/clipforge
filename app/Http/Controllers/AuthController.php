<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function showLogin()
    {
        if (session('authenticated')) {
            return redirect('/');
        }

        return view('auth.login');
    }

    public function login(Request $request)
    {
        $request->validate([
            'password' => ['required', 'string'],
        ]);

        if ($request->password === config('clipforge.studio_password')) {
            $request->session()->put('authenticated', true);

            return redirect('/');
        }

        return back()->withErrors(['password' => 'Incorrect password'])->withInput();
    }

    public function logout(Request $request)
    {
        $request->session()->forget('authenticated');
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }
}
