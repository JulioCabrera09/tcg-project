<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Services\YgoHashService;
use App\Services\YgoImageMatcher;

class YgoImageMatchController extends Controller
{
    public function match(Request $request)
    {
        $request->validate([
            'image' => 'required|image|max:5120',
        ]);

        $hashService = app(YgoHashService::class);
        $matcher     = app(YgoImageMatcher::class);

        $phash = $hashService->hashFromFile(
            $request->file('image')->getPathname()
        );

        return response()->json([
            'phash' => $phash,
            'matches' => $matcher->match($phash, 5),
        ]);
    }
}
