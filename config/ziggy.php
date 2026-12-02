<?php

return [
    // The route list is printed into every page twice: the @routes script for
    // the browser and the `ziggy` Inertia prop for SSR. Unfiltered that was
    // ~38 KB of every HTML response. Only names the frontend actually passes
    // to route() belong here — a route() call to a name missing from this
    // list throws in the browser and breaks SSR for the whole page.
    'only' => [
        'login',
        'register',
        'password.request',
        'auth.discord.redirect',
        'settings.discord.connect',
        'settings.runelite',
    ],

    // app.js and ssr.js import route() from ziggy-js; the copy @routes would
    // inline is dead weight.
    'skip-route-function' => true,
];
