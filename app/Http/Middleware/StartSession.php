<?php

namespace App\Http\Middleware;

use Illuminate\Session\Middleware\StartSession as BaseStartSession;
use Illuminate\Support\Arr;
use Inertia\Support\Header;

/**
 * Sessions are not locked, so the last request to finish writes what it read
 * at the start. A live page refreshes parts of itself while an action runs, and
 * that wiped the message the action had just flashed. A partial reload that
 * changed nothing itself therefore writes nothing back, unless it asks for the
 * flash: then it shows the message, and has to use it up.
 */
class StartSession extends BaseStartSession
{
    private const READ = 'session.read';

    protected function startSession($request, $session)
    {
        return tap(parent::startSession($request, $session), fn ($started) => $request->attributes->set(self::READ, $this->contents($started)));
    }

    protected function saveSession($request)
    {
        if ($request->isMethod('GET')
            && $request->headers->has(Header::PARTIAL_COMPONENT)
            && ! in_array('flash', explode(',', (string) $request->header(Header::PARTIAL_ONLY)), true)
            && $request->attributes->get(self::READ) === $this->contents($request->session())) {
            return;
        }

        parent::saveSession($request);
    }

    private function contents($session): array
    {
        return [$session->getId(), Arr::except($session->all(), '_flash')];
    }
}
