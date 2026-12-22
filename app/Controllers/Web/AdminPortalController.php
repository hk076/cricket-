<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Config;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\TenantContext;

/**
 * Dedicated Admin & Organizer Backend Entry Portal (`/admin`).
 * Clearly separates backend management from the public cricket preview website.
 */
final class AdminPortalController
{
    public function entry(Request $request): Response
    {
        $userId = Session::get('auth_user_id');
        if (is_int($userId) && $userId > 0) {
            $activeOrgId = Session::get('auth_org_id');
            if (is_int($activeOrgId) && $activeOrgId > 0) {
                return Response::redirect('/dashboard');
            }
            if (TenantContext::isSuperAdmin()) {
                return Response::redirect('/platform/admin');
            }
            return Response::redirect('/organizations');
        }
        return Response::redirect('/admin/login');
    }

    public function showLogin(Request $request): Response
    {
        $userId = Session::get('auth_user_id');
        if (is_int($userId) && $userId > 0) {
            return $this->entry($request);
        }

        return Response::view('admin/login', [
            'title'     => 'Admin Backend Portal — ' . (string) Config::get('app.name'),
            'developer' => (string) Config::get('app.developer'),
            'tagline'   => (string) Config::get('app.tagline'),
            'flash'     => Session::pullFlash(),
            'csrfToken' => Session::csrfToken(),
        ], null, 200);
    }
}
