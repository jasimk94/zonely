<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;

class RolesAndPermissionsSeeder extends Seeder
{
    public const PERMISSIONS = [
        'admin.access' => 'Access the admin panel',
        'customers.view' => 'View customers and their resources',
        'customers.manage' => 'Manage customers, suspend accounts and resources',
        'tenants.manage' => 'Manage resellers and white-label branding',
        'domains.manage' => 'Manage domain inventory and service switches',
        'cloudflare.manage' => 'Manage Cloudflare connections and zones',
        'mail.manage' => 'Manage mail providers and temporary mail policy',
        'plans.manage' => 'Manage plans, features and coupons',
        'billing.manage' => 'Manage subscriptions, orders, payments and invoices',
        'payments.refund' => 'Issue refunds',
        'abuse.manage' => 'Handle abuse reports',
        'support.manage' => 'Handle support tickets',
        'settings.manage' => 'Manage system settings, templates and roles',
        'audit.view' => 'View audit trail, DNS history and logs',
    ];

    public function run(): void
    {
        foreach (self::PERMISSIONS as $name => $label) {
            Permission::updateOrCreate(['name' => $name], ['label' => $label]);
        }
        $all = Permission::pluck('id', 'name');

        $roles = [
            'super_admin' => ['Super administrator', true, array_keys(self::PERMISSIONS)],
            'admin' => ['Administrator', true, array_keys(self::PERMISSIONS)],
            'staff' => ['Support staff', true, ['admin.access', 'customers.view', 'abuse.manage', 'support.manage', 'audit.view']],
            'reseller' => ['Reseller', false, []],
            'customer' => ['Customer', false, []],
        ];
        foreach ($roles as $name => [$label, $staff, $perms]) {
            $role = Role::updateOrCreate(['name' => $name], ['label' => $label, 'is_staff' => $staff]);
            $role->permissions()->sync($all->only($perms)->values());
            Cache::forget('role_permissions:'.$name);
        }
    }
}
