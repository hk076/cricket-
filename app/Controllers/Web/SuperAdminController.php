<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Logger;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\TenantContext;
use App\Repositories\SuperAdminRepository;
use App\Services\AuthService;
use App\Services\StatisticsService;
use Throwable;

/**
 * Platform Super Admin Console (/platform/admin/*).
 * Routes are protected by AuthMiddleware + PlatformAdminMiddleware (+ CSRF on every POST).
 */
final class SuperAdminController
{
    private SuperAdminRepository $repo;

    public function __construct()
    {
        $this->repo = new SuperAdminRepository();
    }

    private function actorId(): int
    {
        return (int) TenantContext::userId();
    }

    /** @param array<string, mixed> $data */
    private function view(string $name, array $data, int $status = 200): Response
    {
        $data['entities'] = SuperAdminRepository::entities();
        $data['flash'] = $data['flash'] ?? Session::pullFlash();
        return Response::view('superadmin/' . $name, $data, 'layouts/superadmin', $status);
    }

    private function back(string $entity, string $type, string $message): Response
    {
        Session::flash($type, $message);
        return Response::redirect($entity !== '' ? '/platform/admin/' . $entity : '/platform/admin');
    }

    public function overview(Request $request): Response
    {
        return $this->view('overview', [
            'title'     => 'Super Admin Console — HK Cricket SaaS',
            'activeNav' => 'overview',
            'counts'    => $this->repo->counts(),
            'audit'     => $this->repo->recentAudit(25),
        ]);
    }

    public function audit(Request $request): Response
    {
        return $this->view('audit', [
            'title'     => 'Audit Log — Super Admin',
            'activeNav' => 'audit',
            'audit'     => $this->repo->recentAudit(200),
        ]);
    }

    public function index(Request $request): Response
    {
        $entity = (string) $request->param('entity', '');
        $cfg = SuperAdminRepository::entities()[$entity] ?? null;
        if ($cfg === null) {
            return $this->view('notfound', ['title' => 'Not Found — Super Admin', 'activeNav' => ''], 404);
        }
        $q = trim((string) ($request->query['q'] ?? ''));
        $orgUuid = trim((string) ($request->query['org'] ?? ''));
        $org = $orgUuid !== '' ? $this->repo->findOrgByUuid($orgUuid) : null;

        return $this->view('list', [
            'title'     => $cfg['label'] . ' — Super Admin',
            'activeNav' => $entity,
            'entity'    => $entity,
            'cfg'       => $cfg,
            'rows'      => $this->repo->listRows($entity, mb_substr($q, 0, 100), $org ? (int) $org['id'] : 0),
            'q'         => $q,
            'orgUuid'   => $org ? (string) $org['uuid'] : '',
            'orgs'      => $this->repo->listOrganizationsBrief(),
            'selfId'    => $this->actorId(),
        ]);
    }

    public function edit(Request $request): Response
    {
        $entity = (string) $request->param('entity', '');
        $cfg = SuperAdminRepository::entities()[$entity] ?? null;
        $row = $cfg ? $this->repo->findByUuid($entity, (string) $request->param('uuid', '')) : null;
        if ($cfg === null || $row === null) {
            return $this->view('notfound', ['title' => 'Not Found — Super Admin', 'activeNav' => $entity], 404);
        }
        return $this->view('edit', [
            'title'       => 'Edit ' . $cfg['label'] . ' — Super Admin',
            'activeNav'   => $entity,
            'entity'      => $entity,
            'cfg'         => $cfg,
            'row'         => $row,
            'errors'      => [],
            'memberships' => $entity === 'users' ? $this->repo->userMemberships((int) $row['id']) : [],
            'orgs'        => $this->repo->listOrganizationsBrief(),
            'roles'       => $this->repo->listRoles(),
            'selfId'      => $this->actorId(),
        ]);
    }

    /**
     * @param array<string, array<string, mixed>> $fields
     * @param array<string, mixed> $input
     * @return array{0: array<string, mixed>, 1: array<string, string>}
     */
    private function validate(array $fields, array $input): array
    {
        $values = [];
        $errors = [];
        foreach ($fields as $col => $f) {
            $type = (string) $f['type'];
            if ($type === 'bool') {
                $values[$col] = !empty($input[$col]) ? 1 : 0;
                continue;
            }
            $raw = trim((string) ($input[$col] ?? ''));
            if ($raw === '') {
                if (!empty($f['required'])) {
                    $errors[$col] = $f['label'] . ' is required.';
                }
                $values[$col] = null;
                if ($type === 'enum') {
                    $errors[$col] = $f['label'] . ' is required.';
                }
                continue;
            }
            switch ($type) {
                case 'email':
                    if (!filter_var($raw, FILTER_VALIDATE_EMAIL)) {
                        $errors[$col] = 'Enter a valid email.';
                    }
                    $values[$col] = mb_strtolower($raw);
                    break;
                case 'int':
                    $iv = filter_var($raw, FILTER_VALIDATE_INT);
                    if ($iv === false || $iv < (int) ($f['min'] ?? 0) || $iv > (int) ($f['max'] ?? PHP_INT_MAX)) {
                        $errors[$col] = $f['label'] . ' must be a number between ' . (int) ($f['min'] ?? 0) . ' and ' . (int) ($f['max'] ?? PHP_INT_MAX) . '.';
                    }
                    $values[$col] = (int) $iv;
                    break;
                case 'date':
                    $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $raw);
                    if (!$d || $d->format('Y-m-d') !== $raw) {
                        $errors[$col] = 'Use date format YYYY-MM-DD.';
                    }
                    $values[$col] = $raw;
                    break;
                case 'datetime':
                    $norm = str_replace('T', ' ', $raw);
                    if (strlen($norm) === 16) {
                        $norm .= ':00';
                    }
                    $d = \DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $norm);
                    if (!$d) {
                        $errors[$col] = 'Use date-time format YYYY-MM-DD HH:MM.';
                    }
                    $values[$col] = $norm;
                    break;
                case 'enum':
                    if (!in_array($raw, (array) $f['options'], true)) {
                        $errors[$col] = 'Choose a valid ' . strtolower((string) $f['label']) . '.';
                    }
                    $values[$col] = $raw;
                    break;
                default:
                    if (mb_strlen($raw) > (int) ($f['max'] ?? 255)) {
                        $errors[$col] = $f['label'] . ' is too long.';
                    }
                    $values[$col] = $raw;
            }
        }
        return [$values, $errors];
    }

    public function update(Request $request): Response
    {
        $entity = (string) $request->param('entity', '');
        $cfg = SuperAdminRepository::entities()[$entity] ?? null;
        $row = $cfg ? $this->repo->findByUuid($entity, (string) $request->param('uuid', '')) : null;
        if ($cfg === null || $row === null) {
            return $this->back($entity !== '' && $cfg ? $entity : '', 'danger', 'Record not found.');
        }

        [$values, $errors] = $this->validate($cfg['fields'], $request->body);

        if ($entity === 'organizations' && isset($values['timezone']) && !in_array((string) $values['timezone'], \DateTimeZone::listIdentifiers(), true)) {
            $errors['timezone'] = 'Use a valid timezone such as Asia/Kolkata.';
        }
        if ($entity === 'users' && (int) $row['id'] === $this->actorId() && ($values['status'] ?? 'active') !== 'active') {
            $errors['status'] = 'You cannot suspend your own account.';
        }

        if ($errors !== []) {
            return $this->view('edit', [
                'title'       => 'Edit ' . $cfg['label'] . ' — Super Admin',
                'activeNav'   => $entity,
                'entity'      => $entity,
                'cfg'         => $cfg,
                'row'         => array_merge($row, $request->body),
                'errors'      => $errors,
                'memberships' => $entity === 'users' ? $this->repo->userMemberships((int) $row['id']) : [],
                'orgs'        => $this->repo->listOrganizationsBrief(),
                'roles'       => $this->repo->listRoles(),
                'selfId'      => $this->actorId(),
                'flash'       => ['type' => 'danger', 'message' => 'Please fix the highlighted fields. / कृपया गलतियाँ ठीक करें।'],
            ], 422);
        }

        $old = array_intersect_key($row, $cfg['fields']);
        try {
            $this->repo->update($entity, (int) $row['id'], $values);
        } catch (Throwable $e) {
            $msg = str_contains($e->getMessage(), 'Duplicate') ? 'That value is already used by another record.' : 'Could not save changes.';
            Logger::error('superadmin.update_failed', ['entity' => $entity, 'error' => $e->getMessage()]);
            Session::flash('danger', $msg);
            return Response::redirect('/platform/admin/' . $entity . '/' . rawurlencode((string) $row['uuid']) . '/edit');
        }
        if ($entity === 'users' && ($values['status'] ?? 'active') === 'suspended') {
            $this->repo->revokeUserSessions((int) $row['id']);
        }
        Logger::audit('platform.' . $entity . '.updated', $cfg['table'], (int) $row['id'], $old, $values,
            isset($row['organization_id']) ? (int) $row['organization_id'] : null, $this->actorId());

        return $this->back($entity, 'success', $cfg['label'] . ': "' . (string) ($values[$cfg['title_col']] ?? $row[$cfg['title_col']] ?? '') . '" saved. / सेव हो गया।');
    }

    public function delete(Request $request): Response
    {
        $entity = (string) $request->param('entity', '');
        $cfg = SuperAdminRepository::entities()[$entity] ?? null;
        $row = $cfg ? $this->repo->findByUuid($entity, (string) $request->param('uuid', '')) : null;
        if ($cfg === null || $row === null) {
            return $this->back($cfg ? $entity : '', 'danger', 'Record not found.');
        }
        $id = (int) $row['id'];
        $name = (string) ($row[$cfg['title_col']] ?? ('#' . $id));
        $orgId = isset($row['organization_id']) ? (int) $row['organization_id'] : null;

        if ((string) ($request->body['confirm_text'] ?? '') !== 'DELETE') {
            return $this->back($entity, 'warning', 'Delete cancelled: type DELETE to confirm. / पुष्टि के लिए DELETE लिखें।');
        }

        try {
            switch ($entity) {
                case 'organizations':
                    $this->repo->deleteOrganization($id);
                    break;
                case 'users':
                    if ($id === $this->actorId()) {
                        return $this->back($entity, 'danger', 'You cannot delete your own account.');
                    }
                    if ($this->repo->userHasScoringHistory($id)) {
                        return $this->back($entity, 'warning', '"' . $name . '" has recorded live-scoring history, so the account cannot be deleted without breaking scorecards. Suspend it instead.');
                    }
                    $this->repo->deleteUser($id);
                    break;
                case 'tournaments':
                    $this->repo->deleteTournament($id);
                    break;
                case 'teams':
                    $this->repo->deleteTeam($id);
                    $this->recalcTournamentsOf($orgId);
                    break;
                case 'players':
                    if ($this->repo->playerHasScoringHistory($id)) {
                        return $this->back($entity, 'warning', '"' . $name . '" appears in ball-by-ball scoring. Delete those matches first, or set the player to Archived instead.');
                    }
                    $this->repo->deletePlayer($id);
                    break;
                case 'venues':
                    $this->repo->deleteVenue($id);
                    break;
                case 'matches':
                    $this->repo->deleteMatch($id);
                    $this->recalcTournament($orgId, (int) ($row['tournament_id'] ?? 0));
                    break;
                case 'scorers':
                    $this->repo->deleteSimple('match_officials', $id);
                    break;
                case 'streams':
                    $this->repo->deleteSimple('streaming_links', $id);
                    break;
                default:
                    return $this->back($entity, 'danger', 'Delete is not supported here.');
            }
        } catch (Throwable $e) {
            Logger::error('superadmin.delete_failed', ['entity' => $entity, 'id' => $id, 'error' => $e->getMessage()]);
            return $this->back($entity, 'danger', 'Could not delete "' . $name . '". Nothing was changed.');
        }

        Logger::audit('platform.' . $entity . '.deleted', $cfg['table'], $id, ['name' => $name], null,
            $entity === 'organizations' ? null : $orgId, $this->actorId());
        return $this->back($entity, 'success', '"' . $name . '" deleted permanently. / हटा दिया गया।');
    }

    private function recalcTournament(?int $orgId, int $tournamentId): void
    {
        if (!$orgId || $tournamentId <= 0) {
            return;
        }
        try {
            $stmt = \App\Core\Database::connection()->prepare('SELECT uuid FROM tournaments WHERE id = :id AND organization_id = :o');
            $stmt->execute([':id' => $tournamentId, ':o' => $orgId]);
            $uuid = $stmt->fetchColumn();
            if ($uuid) {
                (new StatisticsService())->recalculateTournament($orgId, (string) $uuid, $this->actorId());
            }
        } catch (Throwable $e) {
            Logger::warning('superadmin.recalc_failed', ['error' => $e->getMessage()]);
        }
    }

    private function recalcTournamentsOf(?int $orgId): void
    {
        if (!$orgId) {
            return;
        }
        $stmt = \App\Core\Database::connection()->prepare("SELECT id FROM tournaments WHERE organization_id = :o AND status IN ('live','completed','registration')");
        $stmt->execute([':o' => $orgId]);
        foreach ($stmt->fetchAll(\PDO::FETCH_COLUMN) ?: [] as $tid) {
            $this->recalcTournament($orgId, (int) $tid);
        }
    }

    /* ---------------------------- Users ---------------------------- */

    /** @return array<string, mixed>|null */
    private function userFromRoute(Request $request): ?array
    {
        return $this->repo->findByUuid('users', (string) $request->param('uuid', ''));
    }

    private function backToUser(array $user, string $type, string $message): Response
    {
        Session::flash($type, $message);
        return Response::redirect('/platform/admin/users/' . rawurlencode((string) $user['uuid']) . '/edit');
    }

    public function userStatus(Request $request): Response
    {
        $user = $this->userFromRoute($request);
        if (!$user) {
            return $this->back('users', 'danger', 'User not found.');
        }
        $status = (string) ($request->body['status'] ?? '');
        if (!in_array($status, ['active', 'suspended'], true)) {
            return $this->backToUser($user, 'danger', 'Invalid status.');
        }
        if ((int) $user['id'] === $this->actorId()) {
            return $this->backToUser($user, 'danger', 'You cannot change your own status.');
        }
        $this->repo->setUserFlag((int) $user['id'], 'status', $status);
        if ($status === 'suspended') {
            $this->repo->revokeUserSessions((int) $user['id']);
        }
        Logger::audit('platform.users.status', 'users', (int) $user['id'], ['status' => $user['status']], ['status' => $status], null, $this->actorId());
        return $this->backToUser($user, 'success', $user['email'] . ' is now ' . $status . '.');
    }

    public function userSuperAdmin(Request $request): Response
    {
        $user = $this->userFromRoute($request);
        if (!$user) {
            return $this->back('users', 'danger', 'User not found.');
        }
        $make = !empty($request->body['value']) ? 1 : 0;
        if (!$make && (int) $user['id'] === $this->actorId()) {
            return $this->backToUser($user, 'danger', 'You cannot remove your own Super Admin access.');
        }
        if (!$make && (int) $user['is_super_admin'] === 1 && $this->repo->countSuperAdmins() <= 1) {
            return $this->backToUser($user, 'danger', 'At least one active Super Admin must remain.');
        }
        $this->repo->setUserFlag((int) $user['id'], 'is_super_admin', $make);
        Logger::audit('platform.users.super_admin', 'users', (int) $user['id'], ['is_super_admin' => (int) $user['is_super_admin']], ['is_super_admin' => $make], null, $this->actorId());
        return $this->backToUser($user, 'success', $user['email'] . ($make ? ' is now a Super Admin.' : ' is no longer a Super Admin.'));
    }

    public function userRole(Request $request): Response
    {
        $user = $this->userFromRoute($request);
        if (!$user) {
            return $this->back('users', 'danger', 'User not found.');
        }
        $org = $this->repo->findOrgByUuid((string) ($request->body['organization_uuid'] ?? ''));
        if (!$org) {
            return $this->backToUser($user, 'danger', 'Choose an organization.');
        }
        $orgId = (int) $org['id'];
        $roleSlug = (string) ($request->body['role'] ?? '');
        $current = $this->repo->findMembership($orgId, (int) $user['id']);

        if ($current && (string) $current['role_slug'] === 'org_owner' && $roleSlug !== 'org_owner' && $this->repo->countOwners($orgId) <= 1) {
            return $this->backToUser($user, 'danger', 'This is the only owner of ' . $org['name'] . '. Make someone else owner first.');
        }

        if ($roleSlug === 'remove') {
            if (!$current) {
                return $this->backToUser($user, 'info', 'User is not a member of ' . $org['name'] . '.');
            }
            $this->repo->removeMembership($orgId, (int) $user['id']);
            Logger::audit('platform.users.membership_removed', 'organization_members', (int) $current['id'], ['role' => $current['role_slug']], null, $orgId, $this->actorId());
            return $this->backToUser($user, 'success', 'Removed from ' . $org['name'] . '.');
        }

        $role = $this->repo->findRoleBySlug($roleSlug);
        if (!$role) {
            return $this->backToUser($user, 'danger', 'Choose a valid role.');
        }
        $this->repo->upsertMembership($orgId, (int) $user['id'], (int) $role['id'], $this->actorId(), AuthService::generateUuidV4());
        Logger::audit('platform.users.role_set', 'organization_members', null, $current ? ['role' => $current['role_slug']] : null, ['role' => $roleSlug, 'user_id' => (int) $user['id']], $orgId, $this->actorId());
        return $this->backToUser($user, 'success', $user['email'] . ' is now ' . $role['name'] . ' in ' . $org['name'] . '.');
    }

    public function userResetPassword(Request $request): Response
    {
        $user = $this->userFromRoute($request);
        if (!$user) {
            return $this->back('users', 'danger', 'User not found.');
        }
        if ((int) $user['id'] === $this->actorId()) {
            return $this->backToUser($user, 'danger', 'Use your Profile page to change your own password.');
        }
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
        $temp = '';
        for ($i = 0; $i < 10; $i++) {
            $temp .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        $temp .= '@' . random_int(10, 99);
        $this->repo->setUserFlag((int) $user['id'], 'password_hash', AuthService::hashPassword($temp));
        $this->repo->revokeUserSessions((int) $user['id']);
        Logger::audit('platform.users.password_reset', 'users', (int) $user['id'], null, null, null, $this->actorId());
        return $this->backToUser($user, 'success', 'Temporary password for ' . $user['email'] . ': ' . $temp . '  — share it privately; it is shown only once. They should change it after signing in. / यह पासवर्ड केवल एक बार दिखेगा।');
    }
}
