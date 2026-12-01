<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

abstract class Controller
{
    /**
     * Respond to AJAX requests with JSON and to normal form posts with a redirect + flash message.
     *
     * @param  array<string, mixed>  $data
     */
    protected function respond(Request $request, string $message, ?string $redirect = null, array $data = []): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json(array_merge(['message' => $message, 'redirect' => $redirect], $data));
        }

        return ($redirect ? redirect()->to($redirect) : redirect()->back())->with('success', $message);
    }
}
