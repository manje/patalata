<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Territory;
use Illuminate\Http\Request;
use Laravel\Fortify\Fortify;

class RegisterController extends Controller
{
    public function showRegistrationForm()
    {
        $territories = Territory::with('parent')->orderBy('parent_id')->orderBy('name')->get();
        return view('auth.register', compact('territories'));
    }
}
