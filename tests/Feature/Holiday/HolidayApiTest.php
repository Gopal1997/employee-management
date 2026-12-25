<?php

namespace Tests\Feature\Holiday;

use App\Enums\RoleType;
use App\Models\Holiday;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class HolidayApiTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/holidays';

    private function actingAsRole(RoleType $role): static
    {
        return $this->actingAs(User::factory()->withRole($role)->create(), 'sanctum');
    }

    /**
     * @return array<string, array{RoleType}>
     */
    public static function allRoles(): array
    {
        return array_combine(
            array_map(fn (RoleType $role) => $role->value, RoleType::cases()),
            array_map(fn (RoleType $role) => [$role], RoleType::cases()),
        );
    }

    #[DataProvider('allRoles')]
    public function test_every_role_lists_the_current_years_holidays_in_date_order(RoleType $role): void
    {
        $this->travelTo('2026-06-01');
        Holiday::factory()->on('2026-12-25')->create(['name' => 'Christmas']);
        Holiday::factory()->on('2026-01-26')->create(['name' => 'Republic Day']);
        Holiday::factory()->on('2027-01-01')->create(); // next year

        $this->actingAsRole($role)->getJson(self::URL)
            ->assertOk()
            ->assertJsonPath('message', 'Holidays retrieved successfully.')
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.name', 'Republic Day')
            ->assertJsonPath('data.0.date', '2026-01-26')
            ->assertJsonPath('data.0.day', 'Monday')
            ->assertJsonPath('data.1.name', 'Christmas')
            ->assertJsonStructure(['data' => [['id', 'name', 'date', 'day', 'description']], 'links', 'meta']);
    }

    public function test_list_filters_by_year_and_month(): void
    {
        Holiday::factory()->on('2027-01-01')->create();
        Holiday::factory()->on('2027-01-26')->create();
        Holiday::factory()->on('2027-08-15')->create();

        $this->actingAsRole(RoleType::Employee)->getJson(self::URL.'?year=2027')
            ->assertOk()->assertJsonCount(3, 'data');
        $this->actingAsRole(RoleType::Employee)->getJson(self::URL.'?year=2027&month=1')
            ->assertOk()->assertJsonCount(2, 'data');
        $this->actingAsRole(RoleType::Employee)->getJson(self::URL.'?year=1990&month=13')
            ->assertUnprocessable()->assertJsonValidationErrors(['year', 'month']);
    }

    public function test_hr_creates_updates_and_deletes_a_holiday(): void
    {
        $id = $this->actingAsRole(RoleType::Hr)
            ->postJson(self::URL, ['name' => ' Diwali ', 'date' => '2026-11-08', 'description' => 'Festival of lights'])
            ->assertCreated()
            ->assertJsonPath('message', 'Holiday created successfully.')
            ->assertJsonPath('data.name', 'Diwali')
            ->assertJsonPath('data.date', '2026-11-08')
            ->json('data.id');

        $this->actingAsRole(RoleType::Hr)->patchJson(self::URL."/{$id}", ['date' => '2026-11-09'])
            ->assertOk()
            ->assertJsonPath('data.date', '2026-11-09')
            ->assertJsonPath('data.name', 'Diwali');

        $this->actingAsRole(RoleType::Hr)->deleteJson(self::URL."/{$id}")
            ->assertOk()
            ->assertJsonPath('message', 'Holiday deleted successfully.');

        $this->assertDatabaseMissing('holidays', ['id' => $id]);
    }

    public function test_manager_and_employee_cannot_change_holidays(): void
    {
        $holiday = Holiday::factory()->create();

        foreach ([RoleType::Manager, RoleType::Employee] as $role) {
            $this->actingAsRole($role)->postJson(self::URL, ['name' => 'X', 'date' => '2026-03-03'])->assertForbidden();
            $this->actingAsRole($role)->patchJson(self::URL."/{$holiday->id}", ['name' => 'X'])->assertForbidden();
            $this->actingAsRole($role)->deleteJson(self::URL."/{$holiday->id}")->assertForbidden();
        }
    }

    public function test_only_one_holiday_per_date(): void
    {
        Holiday::factory()->on('2026-12-25')->create();
        $other = Holiday::factory()->on('2026-12-31')->create();

        $this->actingAsRole(RoleType::Admin)->postJson(self::URL, ['name' => 'Again', 'date' => '2026-12-25'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.date.0', 'There is already a holiday on this date.');

        $this->actingAsRole(RoleType::Admin)->patchJson(self::URL."/{$other->id}", ['date' => '2026-12-25'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['date']);

        // Keeping its own date is fine.
        $this->actingAsRole(RoleType::Admin)->patchJson(self::URL."/{$other->id}", ['date' => '2026-12-31', 'name' => 'New Year Eve'])
            ->assertOk();
    }

    public function test_create_validates_the_input(): void
    {
        $this->actingAsRole(RoleType::Admin)->postJson(self::URL, ['date' => '25-12-2026'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'date']);
    }

    public function test_working_days_skip_weekends_and_holidays(): void
    {
        Holiday::factory()->on('2026-12-25')->create(['name' => 'Christmas']);

        $this->actingAsRole(RoleType::Employee)
            ->getJson(self::URL.'/working-days?start_date=2026-12-21&end_date=2026-12-31')
            ->assertOk()
            ->assertJsonPath('message', 'Working days counted successfully.')
            ->assertJsonPath('data.working_days', 8)
            ->assertJsonPath('data.calendar_days', 11)
            ->assertJsonPath('data.weekend_days', ['2026-12-26', '2026-12-27'])
            ->assertJsonPath('data.holidays', ['2026-12-25' => 'Christmas']);
    }

    public function test_working_days_validates_the_range(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')->getJson(self::URL.'/working-days?start_date=2026-12-21&end_date=2026-12-20')
            ->assertUnprocessable()->assertJsonValidationErrors(['end_date']);

        $this->actingAs($user, 'sanctum')->getJson(self::URL.'/working-days?start_date=2026-01-01&end_date=2027-01-02')
            ->assertUnprocessable()->assertJsonPath('errors.end_date.0', 'The range can be at most 366 days.');

        $this->actingAs($user, 'sanctum')->getJson(self::URL.'/working-days')
            ->assertUnprocessable()->assertJsonValidationErrors(['start_date', 'end_date']);
    }

    public function test_missing_holiday_returns_404(): void
    {
        $this->actingAsRole(RoleType::Admin)->getJson(self::URL.'/999')->assertNotFound();
    }

    public function test_guests_cannot_see_holidays(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();
    }
}
