<?php

namespace App\Core;

interface Middleware
{
    /**
     * @param Request $request
     * @param callable $next
     * @return mixed
     */
    public function handle(Request $request, callable $next);
}
