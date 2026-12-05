<?php

namespace App\Http\Controllers;

class ProfileController extends Controller
{
    public function edit()
    {
        return response()->view('profile')->header('Cache-Control', 'no-store, private');
    }
}
