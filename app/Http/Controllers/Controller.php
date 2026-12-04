<?php

namespace App\Http\Controllers;

use App\Models\User;

abstract class Controller
{
    /**
     * Resolve the currently authenticated user for admin/member contexts (supports both dedicated admin guard and web guard).
     */
    protected function resolveAdminUser(): ?User
    {
        return auth('admin')->user() ?? auth('web')->user() ?? auth()->user();
    }

    /**
     * Resolve the currently authenticated user across all portal guards.
     */
    protected function resolveAnyUser(): ?User
    {
        foreach (['admin', 'finance', 'kasir', 'karyawan', 'web'] as $guard) {
            if ($user = auth($guard)->user()) {
                return $user;
            }
        }

        return auth()->user();
    }
}
