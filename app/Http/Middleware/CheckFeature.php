<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckFeature
{
    /**
     * Allow the request only when the user has the given ISF feature
     * and, where applicable, the corresponding CRUD permission ('create' | 'edit' | 'delete').
     * Super-admin always passes (see User::hasFeature() / User::hasFeatureAction()).
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next, string $feature, ?string $action = null): Response
    {
        $user = $request->user();
        if (! $user || ! $user->hasFeature($feature)) {
            abort(403, 'Anda tidak memiliki akses ke fitur ini.');
        }

        // Inline image upload inside rich-text editor is permitted if user can create or edit.
        if ($action === null && str_ends_with(strtolower($request->path()), 'media/upload')) {
            if (! $user->hasFeatureAction($feature, 'create') && ! $user->hasFeatureAction($feature, 'edit')) {
                abort(403, 'Anda tidak memiliki izin unggah media pada fitur ini.');
            }

            return $next($request);
        }

        $requiredAction = $action ?? $this->inferCrudAction($request);
        if ($requiredAction !== null && ! $user->hasFeatureAction($feature, $requiredAction)) {
            $label = match ($requiredAction) {
                'create' => 'menambah',
                'edit' => 'mengubah',
                'delete' => 'menghapus',
                default => $requiredAction,
            };
            abort(403, "Anda tidak memiliki izin untuk {$label} data pada fitur ini.");
        }

        return $next($request);
    }

    private function inferCrudAction(Request $request): ?string
    {
        $method = strtoupper($request->method());
        $routeName = (string) ($request->route()?->getName() ?? '');

        if (in_array($method, ['PUT', 'PATCH'], true)) {
            return 'edit';
        }

        if ($method === 'DELETE') {
            return 'delete';
        }

        if ($method === 'POST') {
            if (str_ends_with($routeName, '.batch')) {
                return $request->input('action') === 'delete' ? 'delete' : 'edit';
            }

            foreach (['reorder', 'hero', 'toggle', 'set-featured', 'approve', 'reject', 'deactivate-menu'] as $editToken) {
                if (str_contains($routeName, $editToken)) {
                    return 'edit';
                }
            }

            return 'create';
        }

        if ($method === 'GET' || $method === 'HEAD') {
            if (str_ends_with($routeName, '.create')) {
                return 'create';
            }
            if (str_ends_with($routeName, '.edit')) {
                return 'edit';
            }
        }

        return null;
    }
}
