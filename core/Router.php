<?php

namespace App\Core;

use WP_Error;
use App\Core\Middleware\MiddlewareInterface;
use App\Core\Exceptions\ApiException;
use App\Core\Http\Response;

class Router
{
    private static array $middlewares = [];

    public static function get(string $route, string $action, array $middlewares = []): void
    {
        self::registerRoute('GET', $route, $action, $middlewares);
    }

    public static function post(string $route, string $action, array $middlewares = []): void
    {
        self::registerRoute('POST', $route, $action, $middlewares);
    }

    public static function put(string $route, string $action, array $middlewares = []): void
    {
        self::registerRoute('PUT', $route, $action, $middlewares);
    }

    public static function patch(string $route, string $action, array $middlewares = []): void
    {
        self::registerRoute('PATCH', $route, $action, $middlewares);
    }

    public static function delete(string $route, string $action, array $middlewares = []): void
    {
        self::registerRoute('DELETE', $route, $action, $middlewares);
    }

    private static function registerRoute(string $method, string $route, string $action, array $middlewares): void
    {
        // Convert Laravel-style route parameters {param} to WordPress REST API regex format
        // {id} -> (?P<id>[\d]+) - only digits
        // {slug} -> (?P<slug>[^\/]+) - any characters except forward slash
        $route = preg_replace_callback('/\{(\w+)\}/', function($matches) {
            $paramName = $matches[1];
            $lowerName = strtolower($paramName);
            $isNumeric = preg_match('/id$/', $lowerName);
            $pattern = $isNumeric ? '[\d]+' : '[^\/]+';
            return '(?P<' . $paramName . '>' . $pattern . ')';
        }, $route);
        
        register_rest_route('api/v1', $route, [
            'methods' => $method,
            'callback' => self::resolve($action, $middlewares),
            'permission_callback' => '__return_true'
        ]);
    }

    private static function resolve(string $action, array $middlewares): callable
    {
        return function ($request) use ($action, $middlewares) {
            try {
                $pipeline = self::createPipeline($action, $middlewares);
                return $pipeline($request);
            } catch (ApiException $e) {
                return Response::error(
                    $e->getMessage(),
                    $e->getStatusCode(),
                    $e->getErrors()
                );
            } catch (\Exception $e) {
                return Response::serverError($e->getMessage());
            }
        };
    }

    private static function createPipeline(string $action, array $middlewares): callable
    {
        $pipeline = function ($request) use ($action) {
            [$controllerClass, $method] = explode('@', $action);
            $controllerClass = 'App\\Controllers\\' . $controllerClass;

            if (!class_exists($controllerClass)) {
                throw new \Exception('Controller not found');
            }

            $controller = new $controllerClass;
            if (!method_exists($controller, $method)) {
                throw new \Exception('Method not found in controller');
            }

            return call_user_func([$controller, $method], $request);
        };

        foreach (array_reverse($middlewares) as $middleware) {
            if (!is_subclass_of($middleware, MiddlewareInterface::class)) {
                throw new \Exception('Invalid middleware class');
            }

            $pipeline = function ($request) use ($middleware, $pipeline) {
                $instance = new $middleware();
                return $instance->handle($request, $pipeline);
            };
        }

        return $pipeline;
    }
}