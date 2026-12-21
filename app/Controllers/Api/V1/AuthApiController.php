<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\AuthService;

/**
 * Identity-Only Authentication REST API (/api/v1/auth/*).
 * Never exposes password hashes or organization permissions.
 */
final class AuthApiController
{
    private AuthService $auth;

    public function __construct()
    {
        $this->auth = new AuthService();
    }

    public function csrf(Request $request): Response
    {
        return Response::json(true, 'CSRF token issued.', [
            'csrf_token' => Session::csrfToken(),
        ]);
    }

    public function register(Request $request): Response
    {
        $result = $this->auth->register($request->body, $request->ip);
        if (!$result['ok']) {
            return Response::json(false, $result['message'], null, $result['errors'] ?? [], 422);
        }

        $payload = ['user' => $result['user']];
        if (!empty($result['dev_verify_url'])) {
            $payload['dev_verify_url'] = $result['dev_verify_url'];
        }
        return Response::json(true, $result['message'], $payload, [], 201);
    }

    public function login(Request $request): Response
    {
        $result = $this->auth->login(
            (string) ($request->body['email'] ?? ''),
            (string) ($request->body['password'] ?? ''),
            $request->ip,
            (string) ($request->header('user-agent', '') ?? '')
        );

        if (!$result['ok']) {
            return Response::json(false, $result['message'], null, $result['errors'] ?? [], $result['status_code']);
        }

        return Response::json(true, $result['message'], [
            'user'       => $result['user'],
            'csrf_token' => Session::csrfToken(),
        ]);
    }

    public function logout(Request $request): Response
    {
        $this->auth->logout();
        return Response::json(true, 'Signed out successfully.');
    }

    public function me(Request $request): Response
    {
        $user = $this->auth->currentUser();
        if (!$user) {
            return Response::json(false, 'Authentication required.', null, [], 401);
        }
        return Response::json(true, 'Authenticated user identity.', ['user' => $user]);
    }

    public function forgotPassword(Request $request): Response
    {
        $result = $this->auth->requestPasswordReset((string) ($request->body['email'] ?? ''), $request->ip);
        $data = !empty($result['dev_reset_url']) ? ['dev_reset_url' => $result['dev_reset_url']] : null;
        return Response::json(true, $result['message'], $data);
    }

    public function resetPassword(Request $request): Response
    {
        $result = $this->auth->resetPassword(
            (string) ($request->body['token'] ?? ''),
            (string) ($request->body['password'] ?? ''),
            (string) ($request->body['password_confirmation'] ?? '')
        );
        if (!$result['ok']) {
            return Response::json(false, $result['message'], null, $result['errors'] ?? [], 422);
        }
        return Response::json(true, $result['message']);
    }

    public function verifyEmail(Request $request): Response
    {
        $result = $this->auth->verifyEmailToken((string) ($request->body['token'] ?? ''));
        return Response::json($result['ok'], $result['message'], null, [], $result['ok'] ? 200 : 422);
    }

    public function updateProfile(Request $request): Response
    {
        $user = $this->auth->currentUser();
        if (!$user) {
            return Response::json(false, 'Authentication required.', null, [], 401);
        }

        $result = $this->auth->updateProfile((int) $user['id'], $request->body);
        if (!$result['ok']) {
            return Response::json(false, $result['message'], null, $result['errors'] ?? [], 422);
        }
        return Response::json(true, $result['message'], ['user' => $this->auth->currentUser()]);
    }

    public function changePassword(Request $request): Response
    {
        $user = $this->auth->currentUser();
        if (!$user) {
            return Response::json(false, 'Authentication required.', null, [], 401);
        }

        $result = $this->auth->changePassword(
            (int) $user['id'],
            (string) ($request->body['current_password'] ?? ''),
            (string) ($request->body['new_password'] ?? ''),
            (string) ($request->body['new_password_confirmation'] ?? '')
        );
        if (!$result['ok']) {
            return Response::json(false, $result['message'], null, $result['errors'] ?? [], 422);
        }
        return Response::json(true, $result['message']);
    }

    public function sessions(Request $request): Response
    {
        $user = $this->auth->currentUser();
        if (!$user) {
            return Response::json(false, 'Authentication required.', null, [], 401);
        }
        return Response::json(true, 'Active sessions.', ['sessions' => $this->auth->getActiveSessions((int) $user['id'])]);
    }

    public function loginHistory(Request $request): Response
    {
        $user = $this->auth->currentUser();
        if (!$user) {
            return Response::json(false, 'Authentication required.', null, [], 401);
        }
        return Response::json(true, 'Login history.', ['history' => $this->auth->getLoginHistory((int) $user['id'])]);
    }
}
