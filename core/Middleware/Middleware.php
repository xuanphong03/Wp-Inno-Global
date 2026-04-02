<?php

namespace App\Core\Middleware;

abstract class Middleware implements MiddlewareInterface
{
    abstract public function handle($request, callable $next);
}