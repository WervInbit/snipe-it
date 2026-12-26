<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\SameOriginRedirect;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Where a page that still has something to save sends someone to sign in. By
 * the time this shows, that worked.
 */
class SignedInAgainController extends Controller
{
    public function __invoke(Request $request): View
    {
        $back = $request->query('back');

        return view('auth.signed-in', [
            'back' => is_string($back) ? SameOriginRedirect::sanitize($back) : null,
        ]);
    }
}
