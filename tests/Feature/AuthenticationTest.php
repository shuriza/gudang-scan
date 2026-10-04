<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected bool $authenticate = false;

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/')->assertRedirect(route('login'));
    }

    public function test_login_page_renders_for_guest(): void
    {
        $this->get('/login')->assertOk()->assertSee('Pilih operator');
    }

    public function test_operator_can_login_with_valid_pin(): void
    {
        $operator = User::factory()->withPin('4321')->create();

        Livewire::test('login')
            ->call('selectOperator', $operator->id)
            ->set('pin', '4321')
            ->call('login')
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($operator);
    }

    public function test_login_rejects_unknown_pin(): void
    {
        $operator = User::factory()->withPin('4321')->create();

        Livewire::test('login')
            ->call('selectOperator', $operator->id)
            ->set('pin', '0000')
            ->call('login')
            ->assertSet('error', 'PIN salah.');

        $this->assertGuest();
    }

    public function test_operator_cannot_open_admin_settings(): void
    {
        $operator = User::factory()->create();

        $this->actingAs($operator)->get('/settings')->assertForbidden();
    }

    public function test_admin_can_open_settings(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get('/settings')->assertOk();
    }

    public function test_operator_cannot_manage_product_master(): void
    {
        $operator = User::factory()->create();

        Livewire::actingAs($operator)
            ->test('products')
            ->call('createProduct')
            ->assertForbidden();
    }

    public function test_operator_cannot_escalate_privileges_via_settings(): void
    {
        $operator = User::factory()->create();

        Livewire::actingAs($operator)->test('settings')->assertForbidden();

        $this->assertSame(User::ROLE_OPERATOR, $operator->fresh()->role);
        $this->assertSame(0, User::query()->where('role', User::ROLE_ADMIN)->count());
    }

    public function test_operator_cannot_delete_operators_via_settings(): void
    {
        $operator = User::factory()->create();
        $other = User::factory()->create();

        Livewire::actingAs($operator)->test('settings')->assertForbidden();

        $this->assertDatabaseHas('users', ['id' => $other->id]);
    }

    public function test_admin_creates_operator_who_can_then_login(): void
    {
        $admin = User::factory()->admin()->create();

        Livewire::actingAs($admin)
            ->test('settings')
            ->set('operatorName', 'Petugas Baru')
            ->set('operatorPin', '9876')
            ->set('operatorRole', User::ROLE_OPERATOR)
            ->call('saveOperator')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('users', ['name' => 'Petugas Baru', 'role' => User::ROLE_OPERATOR]);

        $created = User::where('name', 'Petugas Baru')->firstOrFail();

        Livewire::test('login')
            ->call('selectOperator', $created->id)
            ->set('pin', '9876')
            ->call('login')
            ->assertRedirect(route('dashboard'));
    }
}
