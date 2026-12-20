<?php

namespace App\Http\Controllers;

use App\Models\Territory;
use Illuminate\Http\Request;

class TerritoryController extends Controller
{
    public function show(Request $request, string $slug)
    {
        $territory = Territory::with('parent')->where('slug', $slug)->firstOrFail();
        return response()->json(
            $territory->GetActivity(),
            200,
            ['Content-Type' => 'application/activity+json']
        );
    }
}
