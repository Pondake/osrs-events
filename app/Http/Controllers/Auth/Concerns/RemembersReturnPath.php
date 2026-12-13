<?php

namespace App\Http\Controllers\Auth\Concerns;

use Illuminate\Http\Request;

trait RemembersReturnPath
{
    /**
     * `?return=/events/…` on the login and signup pages becomes the intended
     * URL, so every way in (password, signup, Discord) lands back on the page
     * that sent the visitor. Only a same-site path: `//host` and `/\host` are
     * read by browsers as another origin.
     */
    protected function rememberReturnPath(Request $request): void
    {
        $path = $request->query('return');

        if (is_string($path) && preg_match('#^/(?![/\\\\])#', $path)) {
            redirect()->setIntendedUrl($path);
        }
    }
}
