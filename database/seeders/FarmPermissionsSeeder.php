<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class FarmPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $models = [
            'BreederTray',
            'DailyReport',
            'Task',
            'WorkShift',
            'InventoryMovement',
            'Batch',
            'Transaction',
            'WorkSession',
        ];

        $actions = ['ViewAny', 'View', 'Create', 'Update', 'Delete'];

        $allPermissions = [];
        foreach ($models as $model) {
            foreach ($actions as $action) {
                $name = "{$action}:{$model}";
                Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
                $allPermissions[] = $name;
            }
        }

        // super_admin & supervisor: full access
        foreach (['super_admin', User::ROLE_SUPERVISOR] as $roleName) {
            $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
            $role->givePermissionTo($allPermissions);
        }

        // team: operational access (view/create/update production, reports, trays, tasks)
        $teamRole = Role::firstOrCreate(['name' => User::ROLE_TEAM, 'guard_name' => 'web']);
        $teamRole->givePermissionTo([
            'ViewAny:BreederTray', 'View:BreederTray', 'Update:BreederTray',
            'ViewAny:Batch', 'View:Batch', 'Create:Batch', 'Update:Batch',
            'ViewAny:DailyReport', 'View:DailyReport', 'Create:DailyReport', 'Update:DailyReport',
            'ViewAny:Task', 'View:Task', 'Update:Task',
            'ViewAny:WorkShift', 'View:WorkShift',
            'ViewAny:InventoryMovement', 'View:InventoryMovement',
            'ViewAny:WorkSession', 'View:WorkSession', 'Create:WorkSession', 'Update:WorkSession',
        ]);

        // sales: finance + view-only production
        $salesRole = Role::firstOrCreate(['name' => User::ROLE_SALES, 'guard_name' => 'web']);
        $salesRole->givePermissionTo([
            'ViewAny:Transaction', 'View:Transaction', 'Create:Transaction', 'Update:Transaction',
            'ViewAny:DailyReport', 'View:DailyReport', 'Create:DailyReport',
            'ViewAny:InventoryMovement', 'View:InventoryMovement', 'Create:InventoryMovement',
            'ViewAny:Task', 'View:Task', 'Update:Task',
            'ViewAny:WorkShift', 'View:WorkShift',
        ]);

        // partner: strictly Read-Only across ERP
        $partnerRole = Role::firstOrCreate(['name' => User::ROLE_PARTNER, 'guard_name' => 'web']);
        $readOnlyPermissions = collect($models)
            ->flatMap(fn ($m) => ["ViewAny:{$m}", "View:{$m}"])
            ->all();
        $partnerRole->givePermissionTo($readOnlyPermissions);
    }
}
