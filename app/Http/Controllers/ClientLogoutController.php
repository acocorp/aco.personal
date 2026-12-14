<?php

namespace App\Http\Controllers;

use App\Actions\Clients\SignIn;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ClientLogoutController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        Auth::guard('client')->logout();
        $request->session()->forget(SignIn::PROFILES);
        $request->session()->regenerateToken();

        return redirect()->route('client.login');
    }
}
