# Equipment access

The equipment permission catalog is defined in `App\Support\EquipmentPermissions` and registered by both the permission seeder and the `2026_12_27_100001_register_equipment_permissions` migration. The existing Settings → Permissions page lists these permissions under Equipment and allows granting or revoking them per role.

The upgrade grants equipment viewing to every existing web role, plus existing users without a role that grants viewing. Equipment changes are assigned to the existing `maintenance_staff` (Thaer), `maintenance_manager` (Ahmad Al-Homran), and `project_manager` (Mohammad Al-Zaatreh) roles. The super administrator retains the application's existing full-access behavior. New employees assigned to these roles inherit their equipment access; administrators can adjust it from the permission editor.

The migration updates equipment grants only, removes previous equipment write grants from other roles and direct user assignments, and preserves access to other modules. It can be retried safely. Its rollback intentionally retains access assignments because previous custom grants cannot be reconstructed.

For an existing installation, apply this migration instead of rerunning all seeders:

```sh
php artisan migrate --path=database/migrations/2026_12_27_100001_register_equipment_permissions.php --force
```

Each equipment route and write control checks its corresponding permission. Subtypes have separate create/edit/delete permissions. Model and unit reading limits also require `equipment.reading_limits.manage`; editing other fields without that permission preserves existing limits.

Verification:

```sh
php vendor/phpunit/phpunit/phpunit --filter 'EquipmentPermissionsTest|PermissionManagementTest|SeededUserAccessTest'
```

Coverage includes every equipment section, QR access, permission assignment/revocation, blocked direct requests to every equipment write route, existing-installation upgrades, and reading-limit authorization.
