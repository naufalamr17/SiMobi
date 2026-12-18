<?php

namespace App\Policies;

use App\Models\User;
use App\Repositories\Directory;

class CompanyPolicy
{
    public const PERMISSIONS = ['admin', 'activate', 'maintain', 'submit', 'approve', 'issue', 'actual', 'reports', 'export', 'override', 'combined', 'docs'];

    public const ROLES = [
        'Administrator' => self::PERMISSIONS,
        'Creator' => ['submit', 'maintain', 'reports', 'export'],
        'Approver' => ['approve'],
        'User' => ['submit'],
    ];

    public static function role(array $permissions): string
    {
        foreach (self::ROLES as $role => $grants) {
            if (! array_diff($grants, $permissions) && ! array_diff($permissions, $grants)) {
                return $role;
            }
        }

        return 'Custom';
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

    public function require(User $user, string $id, string $ability, ?string $branch = null): object
    {
        $company = $this->directory->memberships($user)->get($id);
        abort_unless($company && $this->allows($company, $ability, $branch), 403);

        return $company;
    }
}
