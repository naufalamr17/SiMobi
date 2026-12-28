<?php

namespace App\Policies;

use App\Models\User;
use App\Repositories\Directory;
use Illuminate\Support\Collection;

class CompanyPolicy
{
    public const PERMISSIONS = ['admin', 'activate', 'maintain', 'submit', 'approve', 'issue', 'actual', 'reports', 'export', 'override', 'combined', 'docs'];

    public const ROLES = [
        'Administrator' => self::PERMISSIONS,
        'Creator' => ['submit', 'maintain', 'reports', 'export'],
        'Approver' => ['approve'],
        'Operations' => ['issue', 'actual', 'reports', 'export'],
        'User' => ['submit'],
    ];

    public const EDITABLE = ['submit', 'approve', 'issue', 'actual', 'maintain', 'reports', 'export', 'docs'];

    public const MENU = [
        'Requests & changes' => 'submit',
        'Approvals' => 'approve',
        'Ticket booking' => 'issue',
        'Actual costs' => 'actual',
        'Employees & roster' => 'maintain',
        'Reports & RAB' => 'reports',
        'Export' => 'export',
        'API documentation' => 'docs',
        'Company administration' => 'admin',
        'Company activation' => 'activate',
        'Approval overrides' => 'override',
        'Combined reports' => 'combined',
    ];

    public static function matrix(object $company): array
    {
        return ! empty($company->role_matrix) ? json_decode($company->role_matrix, true) : self::ROLES;
    }

    public static function role(object $member): ?string
    {
        return $member->role ?? self::roleFor(json_decode($member->permissions, true));
    }

    public static function roleFor(array $permissions): ?string
    {
        foreach (self::ROLES as $role => $grants) {
            if (! array_diff($grants, $permissions) && ! array_diff($permissions, $grants)) {
                return $role;
            }
        }

        return null;
    }

    public function __construct(private Directory $directory) {}

    public function allows(object $company, string $ability, ?string $branch = null): bool
    {
        if (! in_array($ability, $company->permissions, true)) {
            return false;
        }
        if (! in_array($ability, ['admin', 'activate', 'docs'], true) && ! $company->linked) {
            return false;
        }

        return ! $branch || in_array('*', $company->branches, true) || in_array($branch, $company->branches, true);
    }

    public function canFinalize(object $company): bool
    {
        return $this->allows($company, 'admin') && $this->allows($company, 'override');
    }

    public function scopes(User $user, string $ability, ?string $id, bool $includeDeleted = false): Collection
    {
        $scopes = $this->directory->memberships($user, $includeDeleted)
            ->filter(fn (object $company) => $this->allows($company, $ability)
                && ($ability !== 'admin' || in_array('*', $company->branches, true)));
        abort_if($scopes->isEmpty() || ($id !== null && ! $scopes->has($id)), 403);

        return $scopes;
    }

    public function require(User $user, string $id, string $ability, ?string $branch = null): object
    {
        $company = $this->directory->memberships($user)->get($id);
        abort_unless($company && $this->allows($company, $ability, $branch), 403);

        return $company;
    }
}
