<?php

namespace Tests\Feature;

use App\Models\Farm;
use App\Models\Role;
use App\Models\User;
use App\Services\ManualAnalysisAggregateService;
use App\Services\MonitoringAggregateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RoleAccessTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $owner;

    private User $otherOwner;

    private User $peternak;

    private Farm $farm;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Admin', 'Owner', 'Peternak'] as $name) {
            Role::create(['name' => $name]);
        }

        $this->admin = $this->makeUser('admin', 1);
        $this->owner = $this->makeUser('owner', 2);
        $this->otherOwner = $this->makeUser('owner-lain', 2);
        $this->peternak = $this->makeUser('peternak', 3);
        $this->farm = Farm::create([
            'owner_id' => $this->owner->user_id,
            'peternak_id' => $this->peternak->user_id,
            'farm_name' => 'Kandang Uji',
        ]);
    }

    public function test_request_without_token_gets_401(): void
    {
        $this->getJson('/api/admin/users')->assertUnauthorized();
        $this->postJson('/api/simulation/iot', $this->iotData())->assertUnauthorized();
    }

    public function test_only_admin_can_open_admin_endpoints(): void
    {
        foreach ([$this->owner, $this->peternak] as $user) {
            Sanctum::actingAs($user);
            $this->getJson('/api/admin/users')->assertForbidden();
            $this->deleteJson("/api/admin/users/{$this->otherOwner->user_id}")->assertForbidden();
        }

        $this->assertModelExists($this->otherOwner);

        Sanctum::actingAs($this->admin);
        $this->getJson('/api/admin/users')->assertOk();
    }

    public function test_owner_and_peternak_endpoints_are_separated(): void
    {
        Sanctum::actingAs($this->peternak);
        $this->getJson('/api/owner/dashboard')->assertForbidden();
        $this->getJson('/api/peternak/profile')->assertOk();

        Sanctum::actingAs($this->owner);
        $this->getJson('/api/peternak/profile')->assertForbidden();
        $this->getJson('/api/owner/dashboard')->assertOk();
    }

    public function test_only_admin_can_send_simulation_data(): void
    {
        Sanctum::actingAs($this->peternak);
        $this->postJson('/api/simulation/iot', $this->iotData())->assertForbidden();
        $this->assertDatabaseCount('iot_data', 0);

        Sanctum::actingAs($this->admin);
        $this->postJson('/api/simulation/iot', $this->iotData())->assertOk();
        $this->assertDatabaseCount('iot_data', 1);
    }

    public function test_farm_charts_are_only_visible_to_admin_and_people_of_that_farm(): void
    {
        // The real queries use MySQL functions that SQLite does not have.
        $this->mock(MonitoringAggregateService::class)->shouldReceive('aggregate')->andReturn([]);
        $this->mock(ManualAnalysisAggregateService::class)->shouldReceive('aggregate')->andReturn([]);

        $query = "?farm_id={$this->farm->farm_id}&date=2026-01-01&range=1_day";

        foreach (['monitoring', 'analysis'] as $type) {
            Sanctum::actingAs($this->otherOwner);
            $this->getJson("/api/{$type}/aggregate{$query}")->assertForbidden();

            foreach ([$this->admin, $this->owner, $this->peternak] as $user) {
                Sanctum::actingAs($user);
                $this->getJson("/api/{$type}/aggregate{$query}")->assertOk();
            }
        }
    }

    public function test_validation_error_returns_422_with_field_errors(): void
    {
        $this->postJson('/api/login', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['username', 'password']);
    }

    private function makeUser(string $username, int $roleId): User
    {
        return User::create([
            'role_id' => $roleId,
            'username' => $username,
            'email' => "{$username}@example.test",
            'password' => 'password',
            'name' => $username,
        ]);
    }

    /**
     * @return array<string, int>
     */
    private function iotData(): array
    {
        return ['farm_id' => $this->farm->farm_id, 'temperature' => 30, 'humidity' => 60, 'ammonia' => 10];
    }
}
