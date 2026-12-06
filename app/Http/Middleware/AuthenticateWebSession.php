<?php

namespace App\Http\Middleware;

use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Session\Middleware\AuthenticateSession;

/**
 * Ensures session authentication always resolves against the stateful `web`
 * guard even if a preceding API request in the same worker/process switched
 * the default auth driver to Sanctum's stateless `RequestGuard`.
 */
class AuthenticateWebSession extends AuthenticateSession
{
    public function __construct(AuthFactory $auth)
    {
        parent::__construct($auth);
    }

    /**
     * @return Guard&StatefulGuard
     */
    protected function guard(): Guard
    {
        /** @var Guard&StatefulGuard $guard */
        $guard = $this->auth->guard('web');

        return $guard;
    }
}
