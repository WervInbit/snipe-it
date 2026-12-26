<?php

namespace App\Http\Middleware;

use App\Services\InterruptedFormService;
use Closure;
use Illuminate\Http\Request;

/**
 * Gives a form back what was filled in on it before the login ran out.
 */
class RefillInterruptedForm
{
    public function __construct(private readonly InterruptedFormService $forms)
    {
    }

    /**
     * @return mixed
     */
    public function handle(Request $request, Closure $next)
    {
        if (
            $request->isMethod('GET')
            && $request->hasSession()
            && ! $request->expectsJson()
            && $request->user()
            && $this->forms->refill($request)
        ) {
            $request->session()->now('warning', trans('general.form_not_saved_yet'));
        }

        return $next($request);
    }
}
