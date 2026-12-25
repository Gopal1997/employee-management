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

    case HolidaysView = 'holidays.view';
    case HolidaysCreate = 'holidays.create';
    case HolidaysUpdate = 'holidays.update';
    case HolidaysDelete = 'holidays.delete';

    case LeaveTypesView = 'leave-types.view';
    case LeaveTypesCreate = 'leave-types.create';
    case LeaveTypesUpdate = 'leave-types.update';
    case LeaveTypesDelete = 'leave-types.delete';

    case LeaveBalancesView = 'leave-balances.view';
    case LeaveRequestsView = 'leave-requests.view';
    case LeaveRequestsCreate = 'leave-requests.create';
    case LeaveRequestsReview = 'leave-requests.review';

    case AttendanceView = 'attendance.view';
    case AttendanceMark = 'attendance.mark';
    case AttendanceUpdate = 'attendance.update';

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
            self::HolidaysView => 'View holidays',
            self::HolidaysCreate => 'Create holidays',
            self::HolidaysUpdate => 'Update holidays',
            self::HolidaysDelete => 'Delete holidays',
            self::LeaveTypesView => 'View leave types',
            self::LeaveTypesCreate => 'Create leave types',
            self::LeaveTypesUpdate => 'Update leave types',
            self::LeaveTypesDelete => 'Delete leave types',
            self::LeaveBalancesView => 'View leave balances',
            self::LeaveRequestsView => 'View leave requests',
            self::LeaveRequestsCreate => 'Apply for leave',
            self::LeaveRequestsReview => 'Approve or reject leave',
            self::AttendanceView => 'View attendance',
            self::AttendanceMark => 'Check in and out',
            self::AttendanceUpdate => 'Correct attendance',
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
            self::HolidaysView => 'List holidays and count working days.',
            self::HolidaysCreate => 'Add company holidays.',
            self::HolidaysUpdate => 'Edit company holidays.',
            self::HolidaysDelete => 'Delete company holidays.',
            self::LeaveTypesView => 'List and open leave types.',
            self::LeaveTypesCreate => 'Add leave types (e.g. Casual, Sick).',
            self::LeaveTypesUpdate => 'Edit leave types and their yearly days.',
            self::LeaveTypesDelete => 'Delete leave types.',
            self::LeaveBalancesView => 'See leave balances in your scope (Admin and HR: everyone; others: themself and their team).',
            self::LeaveRequestsView => 'See leave requests in your scope.',
            self::LeaveRequestsCreate => 'Apply for leave and cancel your own pending requests.',
            self::LeaveRequestsReview => 'Approve or reject leave in your scope (a Manager: their own team), never your own.',
            self::AttendanceView => 'See attendance and monthly summaries in your scope.',
            self::AttendanceMark => 'Check in and check out for yourself.',
            self::AttendanceUpdate => 'Correct attendance records in your scope, never your own.',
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
            self::DepartmentsView,
            self::HolidaysView,
            self::LeaveTypesView,
            self::LeaveBalancesView,
            self::LeaveRequestsView,
            self::LeaveRequestsCreate,
            self::AttendanceView,
            self::AttendanceMark => [RoleType::Hr, RoleType::Manager, RoleType::Employee],
            self::LeaveRequestsReview => [RoleType::Hr, RoleType::Manager],
            self::EmployeesView => [RoleType::Hr, RoleType::Manager],
            self::EmployeesCreate,
            self::EmployeesUpdate,
            self::EmployeesImport,
            self::DataTransfersView,
            self::HolidaysCreate,
            self::HolidaysUpdate,
            self::HolidaysDelete,
            self::AttendanceUpdate => [RoleType::Hr],
            default => [],
        };
    }
}
