<?php
namespace OtpLoginPro\WhmcsOtp\Support;

if (!defined('WHMCS')) {
    http_response_code(403);
    exit;
}

use WHMCS\Database\Capsule;

/**
 * Resolves administrator access to this addon without trusting browser input.
 */
final class AdminAccess
{
    /**
     * Determine whether the currently authenticated administrator may access an addon.
     *
     * Uses the WHMCS Admin model where available and falls back to the persisted addon
     * Access Control role list for compatibility with older supported WHMCS releases.
     *
     * @param string $module Addon module key.
     * @return bool
     */
    public static function canAccess($module)
    {
        $module = trim((string) $module);
        if ($module === '') {
            return false;
        }

        try {
            if (class_exists('\\WHMCS\\User\\Admin')) {
                $admin = \WHMCS\User\Admin::getAuthenticatedUser();
                if (!$admin) {
                    return false;
                }

                if (method_exists($admin, 'getModulePermissions')) {
                    $permissions = $admin->getModulePermissions();
                    if (self::moduleListContains($permissions, $module)) {
                        return true;
                    }
                }
            }
        } catch (\Exception $e) {
            // Continue with the database-backed compatibility check below.
        }

        $adminId = isset($_SESSION['adminid']) ? (int) $_SESSION['adminid'] : 0;
        if ($adminId <= 0) {
            return false;
        }

        try {
            $roleId = (int) Capsule::table('tbladmins')->where('id', $adminId)->value('roleid');
            if ($roleId <= 0) {
                return false;
            }

            $access = Capsule::table('tbladdonmodules')
                ->where('module', $module)
                ->where('setting', 'access')
                ->value('value');

            if ($access === null || trim((string) $access) === '') {
                return false;
            }

            $roles = preg_split('/[\s,]+/', trim((string) $access), -1, PREG_SPLIT_NO_EMPTY);
            if (!is_array($roles)) {
                return false;
            }

            foreach ($roles as $allowedRoleId) {
                if ((int) $allowedRoleId === $roleId) {
                    return true;
                }
            }
        } catch (\Exception $e) {
            return false;
        }

        return false;
    }

    /**
     * Detect a module key in the varying list shapes returned by WHMCS versions.
     *
     * @param mixed $permissions Module permission list.
     * @param string $module Module key.
     * @return bool
     */
    private static function moduleListContains($permissions, $module)
    {
        if (!is_array($permissions)) {
            return false;
        }

        if (array_key_exists($module, $permissions)) {
            $value = $permissions[$module];
            // WHMCS versions/integrations may expose either a boolean map or a
            // non-empty permission value. Only explicit false-like values deny.
            return !($value === false || $value === 0 || $value === '0' || $value === null || $value === '');
        }

        foreach ($permissions as $key=>$value) {
            if ((string) $key === $module || (string) $value === $module) {
                return true;
            }
        }

        return false;
    }
}
