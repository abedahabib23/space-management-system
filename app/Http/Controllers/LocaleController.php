<?php

namespace App\Http\Controllers;

use App\Http\Middleware\SetLocale;
use App\Http\Requests\Locale\UpdateLocaleRequest;
use Illuminate\Http\RedirectResponse;

class LocaleController extends Controller
{
    /**
     * Remember the chosen language on this device and go back to the same page.
     */
    public function __invoke(UpdateLocaleRequest $request): RedirectResponse
    {
        return back()->withCookie(cookie()->forever(SetLocale::COOKIE, $request->validated('locale')));
    }
}
