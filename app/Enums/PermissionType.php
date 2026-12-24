<?php

namespace App\Enums;

/**
 * The system permissions the API itself checks (stored in permissions.key).
 *
 * Admin always has every permission. The default roles below are given each
 * permission the first time it is seeded; after that the Admin manages them
 * through the API (PUT /roles/{role}/permissions). Admins can also create extra,
 * custom permissions that only the web app uses (e.g. "reports.view").
 */
enum PermissionType: string
{
    case DepartmentsView = 'departments.view';
    case DepartmentsCreate = 'departments.create';
    case DepartmentsUpdate = 'departments.update';
    case DepartmentsDelete = 'departments.delete';

    case EmployeesView = 'employees.view';
    case EmployeesCreate = 'employees.create';
    case EmployeesUpdate = 'employees.update';
    case EmployeesDelete = 'employees.delete';
    case EmployeesImport = 'employees.import';
    case EmployeesExport = 'employees.export';

    case DataTransfersView = 'data-transfers.view';

    public function label(): string
    {
        return match ($this) {
            self::DepartmentsView => 'View departments',
            self::DepartmentsCreate => 'Create departments',
            self::DepartmentsUpdate => 'Update departments',
            self::DepartmentsDelete => 'Delete departments',
            self::EmployeesView => 'View employees',
            self::EmployeesCreate => 'Create employees',
            self::EmployeesUpdate => 'Update employees',
            self::EmployeesDelete => 'Delete employees',
            self::EmployeesImport => 'Import employees',
            self::EmployeesExport => 'Export employees',
            self::DataTransfersView => 'View imports and exports',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::DepartmentsView => 'List and open departments.',
            self::DepartmentsCreate => 'Add new departments.',
            self::DepartmentsUpdate => 'Edit departments.',
            self::DepartmentsDelete => 'Delete empty departments.',
            self::EmployeesView => 'List and open employees in your scope (Admin and HR: everyone; others: their own team).',
            self::EmployeesCreate => 'Add employees and their logins.',
            self::EmployeesUpdate => 'Edit employees in your scope.',
            self::EmployeesDelete => 'Delete employees in your scope.',
            self::EmployeesImport => 'Import employees from a CSV file.',
            self::EmployeesExport => 'Export employees, including salaries, to a CSV file.',
            self::DataTransfersView => 'See the status of your own imports and exports.',
        };
    }

    /**
     * Roles (besides Admin, who has everything) that get this permission by default.
     *
     * @return list<RoleType>
     */
    public function defaultRoles(): array
    {
        return match ($this) {
            self::DepartmentsView => [RoleType::Hr, RoleType::Manager, RoleType::Employee],
            self::EmployeesView => [RoleType::Hr, RoleType::Manager],
            self::EmployeesCreate,
            self::EmployeesUpdate,
            self::EmployeesImport,
            self::DataTransfersView => [RoleType::Hr],
            default => [],
        };
    }
}
