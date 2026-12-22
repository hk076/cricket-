<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\AuthService;

final class AuthController
{
    private AuthService $auth;

    public function __construct()
    {
        $this->auth = new AuthService();
    }

    public function showRegister(Request $request): Response
    {
        if ($this->auth->currentUser() !== null) {
            return Response::redirect('/profile');
        }
        return Response::view('auth/register', [
            'title'  => 'Create Account — HK Cricket SaaS',
            'flash'  => Session::pullFlash(),
            'errors' => [],
            'old'    => [],
        ]);
    }

    public function register(Request $request): Response
    {
        $result = $this->auth->register($request->body, $request->ip);

        if (!$result['ok']) {
            return Response::view('auth/register', [
                'title'  => 'Create Account — HK Cricket SaaS',
                'flash'  => ['type' => 'danger', 'message' => $result['message']],
                'errors' => $result['errors'] ?? [],
                'old'    => [
                    'full_name' => (string) ($request->body['full_name'] ?? ''),
                    'email'     => (string) ($request->body['email'] ?? ''),
                    'phone'     => (string) ($request->body['phone'] ?? ''),
                ],
            ], 'layouts/main', 422);
        }

        if (!empty($result['dev_verify_url'])) {
            Session::set('_dev_verify_url', (string) $result['dev_verify_url']);
        }
        Session::flash('success', $result['message']);
        return Response::redirect('/verify-email');
    }

    public function showLogin(Request $request): Response
    {
        $current = $this->auth->currentUser();
        if ($current !== null) {
            return Response::redirect($this->landingPath((int) ($current['id'] ?? 0)));
        }
        return Response::view('auth/login', [
            'title' => 'Sign In — HK Cricket SaaS',
            'flash' => Session::pullFlash(),
            'old'   => [],
        ]);
    }

    public function login(Request $request): Response
    {
        $email = (string) ($request->body['email'] ?? '');
        $password = (string) ($request->body['password'] ?? '');
        $ua = (string) ($request->header('user-agent', '') ?? '');

        $result = $this->auth->login($email, $password, $request->ip, $ua);

        if (!$result['ok']) {
            return Response::view('auth/login', [
                'title' => 'Sign In — HK Cricket SaaS',
                'flash' => ['type' => 'danger', 'message' => $result['message']],
                'old'   => ['email' => $email],
            ], 'layouts/main', $result['status_code']);
        }

        Session::flash('success', 'Welcome back, ' . (string) ($result['user']['full_name'] ?? 'User') . '. / स्वागत है।');
        return Response::redirect($this->landingPath((int) ($result['user']['id'] ?? 0)));
    }

    /**
     * Where a user lands after sign-in:
     * Super Admin -> /platform/admin; single-organization member -> that org's /dashboard; otherwise the org picker.
     */
    private function landingPath(int $userId): string
    {
        if ($userId <= 0) {
            return '/profile';
        }
        try {
            $stmt = \App\Core\Database::connection()->prepare('SELECT is_super_admin FROM users WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $userId]);
            if ((int) $stmt->fetchColumn() === 1) {
                return '/platform/admin';
            }
            $orgs = new \App\Services\OrganizationService();
            $active = array_values(array_filter(
                $orgs->repository()->listForUser($userId),
                static fn (array $o): bool => (string) ($o['member_status'] ?? $o['status'] ?? 'active') === 'active'
            ));
            if (count($active) === 1 && !empty($active[0]['uuid'])) {
                $res = $orgs->switchOrganization($userId, (string) $active[0]['uuid']);
                if (!empty($res['ok'])) {
                    return '/dashboard';
                }
            }
            return '/organizations';
        } catch (\Throwable $e) {
            return '/profile';
        }
    }

    public function logout(Request $request): Response
    {
        $this->auth->logout();
        Session::configure();
        Session::rotateCsrf();
        Session::flash('info', 'You have been signed out.');
        return Response::redirect('/login');
    }

    public function showForgotPassword(Request $request): Response
    {
        $devResetUrl = Session::get('_dev_reset_url');
        Session::forget('_dev_reset_url');

        return Response::view('auth/forgot-password', [
            'title'       => 'Forgot Password — HK Cricket SaaS',
            'flash'       => Session::pullFlash(),
            'devResetUrl' => is_string($devResetUrl) ? $devResetUrl : null,
        ]);
    }

    public function forgotPassword(Request $request): Response
    {
        $email = (string) ($request->body['email'] ?? '');
        $result = $this->auth->requestPasswordReset($email, $request->ip);

        if (!empty($result['dev_reset_url'])) {
            Session::set('_dev_reset_url', (string) $result['dev_reset_url']);
        }
        Session::flash('success', $result['message']);
        return Response::redirect('/forgot-password');
    }

    public function showResetPassword(Request $request): Response
    {
        $token = (string) ($request->query['token'] ?? '');
        return Response::view('auth/reset-password', [
            'title'  => 'Reset Password — HK Cricket SaaS',
            'token'  => $token,
            'flash'  => Session::pullFlash(),
            'errors' => [],
        ]);
    }

    public function resetPassword(Request $request): Response
    {
        $token = (string) ($request->body['token'] ?? '');
        $password = (string) ($request->body['password'] ?? '');
        $confirm = (string) ($request->body['password_confirmation'] ?? '');

        $result = $this->auth->resetPassword($token, $password, $confirm);
        if (!$result['ok']) {
            return Response::view('auth/reset-password', [
                'title'  => 'Reset Password — HK Cricket SaaS',
                'token'  => $token,
                'flash'  => ['type' => 'danger', 'message' => $result['message']],
                'errors' => $result['errors'] ?? [],
            ], 'layouts/main', 422);
        }

        Session::flash('success', $result['message']);
        return Response::redirect('/login');
    }

    public function showVerifyEmail(Request $request): Response
    {
        $token = (string) ($request->query['token'] ?? '');
        $verifiedResult = null;

        if ($token !== '') {
            $verifiedResult = $this->auth->verifyEmailToken($token);
        }

        $devVerifyUrl = Session::get('_dev_verify_url');
        Session::forget('_dev_verify_url');

        return Response::view('auth/verify-email', [
            'title'          => 'Email Verification — HK Cricket SaaS',
            'flash'          => $verifiedResult !== null
                ? ['type' => $verifiedResult['ok'] ? 'success' : 'danger', 'message' => $verifiedResult['message']]
                : Session::pullFlash(),
            'user'           => $this->auth->currentUser(),
            'verifiedResult' => $verifiedResult,
            'devVerifyUrl'   => is_string($devVerifyUrl) ? $devVerifyUrl : null,
        ]);
    }

    public function resendVerification(Request $request): Response
    {
        $user = $this->auth->currentUser();
        if (!$user) {
            return Response::redirect('/login');
        }
        if ($user['email_verified_at'] !== null) {
            Session::flash('info', 'Your email address is already verified.');
            return Response::redirect('/profile');
        }

        $url = $this->auth->createAndSendEmailVerification((int) $user['id'], (string) $user['email']);
        if ((string) \App\Core\Config::get('app.env') === 'local' && (bool) \App\Core\Config::get('app.debug')) {
            Session::set('_dev_verify_url', $url);
        }
        Session::flash('success', 'A new verification link has been sent to your email address.');
        return Response::redirect('/verify-email');
    }

    public function showProfile(Request $request): Response
    {
        $user = $this->auth->currentUser();
        if (!$user) {
            return Response::redirect('/login');
        }

        return Response::view('auth/profile', [
            'title'        => 'My Profile — HK Cricket SaaS',
            'user'         => $user,
            'sessions'     => $this->auth->getActiveSessions((int) $user['id']),
            'loginHistory' => $this->auth->getLoginHistory((int) $user['id'], 15),
            'flash'        => Session::pullFlash(),
            'errors'       => [],
        ]);
    }

    public function updateProfile(Request $request): Response
    {
        $user = $this->auth->currentUser();
        if (!$user) {
            return Response::redirect('/login');
        }

        $result = $this->auth->updateProfile((int) $user['id'], $request->body);
        Session::flash($result['ok'] ? 'success' : 'danger', $result['message']);
        return Response::redirect('/profile');
    }

    public function changePassword(Request $request): Response
    {
        $user = $this->auth->currentUser();
        if (!$user) {
            return Response::redirect('/login');
        }

        $result = $this->auth->changePassword(
            (int) $user['id'],
            (string) ($request->body['current_password'] ?? ''),
            (string) ($request->body['new_password'] ?? ''),
            (string) ($request->body['new_password_confirmation'] ?? '')
        );

        Session::flash($result['ok'] ? 'success' : 'danger', $result['message']);
        return Response::redirect('/profile');
    }

    public function revokeSession(Request $request): Response
    {
        $user = $this->auth->currentUser();
        if (!$user) {
            return Response::redirect('/login');
        }

        $sessionUuid = trim((string) ($request->body['session_uuid'] ?? ''));
        $revoked = $sessionUuid !== '' && $this->auth->revokeSessionByUuid((int) $user['id'], $sessionUuid);
        Session::flash($revoked ? 'success' : 'warning', $revoked ? 'Session revoked.' : 'Session could not be revoked.');
        return Response::redirect('/profile');
    }

    public function revokeOtherSessions(Request $request): Response
    {
        $user = $this->auth->currentUser();
        if (!$user) {
            return Response::redirect('/login');
        }

        $count = $this->auth->revokeOtherSessions((int) $user['id'], (string) Session::get('auth_session_token', ''));
        Session::flash('success', sprintf('Signed out %d other active session(s).', $count));
        return Response::redirect('/profile');
    }
}
