<?php

namespace App\Http\Controllers;

use App\Actions\Students\SignIn;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class StudentLogoutController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        Auth::guard('student')->logout();
        $request->session()->forget(SignIn::PROFILES);
        $request->session()->regenerateToken();

        return redirect()->route('student.login');
    }
}
