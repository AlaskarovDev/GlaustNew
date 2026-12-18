<?php

namespace Tests\Feature;

use App\Models\LoginLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** «Bu istifadəçi kimi daxil ol»: only the platform owner; the user's company, role and permissions; back from the bar; journalled. */
class ImpersonationTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_owner_acts_as_a_user_and_comes_back(): void
    {
        $owner = $this->makeCompany();
        $owner->forceFill(['is_super_admin' => true])->save();
        $clerk = $this->makeUser($owner->company, 'employee', 'clerk@test.az');
        $before = $clerk->last_login_at;

        $this->actingAs($owner)->get(route('settings.users.index'))->assertOk()->assertSee('Bu istifadəçi kimi daxil ol');
        $this->post(route('settings.users.impersonate', $clerk->id))->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($clerk);
        $this->assertSame($owner->id, session('impersonator_id'));
        $this->get(route('my-work'))->assertOk()->assertSee('kimi daxil olmusunuz')->assertSee('Öz hesabıma qayıt');
        $this->get(route('settings.users.index'))->assertForbidden();   // an employee's permissions, not the owner's
        $this->assertEquals($before, $clerk->fresh()->last_login_at, "the user's own last sign-in stays");

        $this->post(route('impersonation.stop'))->assertRedirect(route('settings.users.index'));
        $this->assertAuthenticatedAs($owner);
        $this->assertNull(session('impersonator_id'));
        $this->assertSame(['impersonate', 'impersonate_end'],
            LoginLog::withoutGlobalScopes()->where('user_id', $owner->id)->where('email', 'clerk@test.az')->orderBy('id')->pluck('event')->all());
    }

    public function test_a_company_admin_cannot_and_nobody_acts_as_the_owner(): void
    {
        $admin = $this->makeCompany();
        $other = $this->makeUser($admin->company, 'admin', 'other@test.az');
        $root = $this->makeUser($admin->company, 'admin', 'root@test.az');
        $root->forceFill(['is_super_admin' => true])->save();

        $this->actingAs($admin)->get(route('settings.users.index'))->assertOk()->assertDontSee('Bu istifadəçi kimi daxil ol');
        $this->post(route('settings.users.impersonate', $other->id))->assertForbidden();
        $this->assertAuthenticatedAs($admin);

        $this->actingAs($root)->post(route('settings.users.impersonate', $root->id))->assertSessionHas('error');
        $this->actingAs($root)->post(route('impersonation.stop'))->assertForbidden();   // not impersonating: nothing to go back to
        $this->assertAuthenticatedAs($root);
    }

    public function test_the_owner_makes_another_account_an_owner_on_the_platform_page(): void
    {
        $admin = $this->makeCompany();
        $root = $this->makeUser($admin->company, 'admin', 'root@test.az');
        $root->forceFill(['is_super_admin' => true])->save();
        $url = fn (User $u) => route('admin.companies.users.update', [$admin->company, $u]);
        $form = fn (User $u, string $owner) => ['name' => $u->name, 'email' => $u->email, 'role_id' => $u->role_id, 'is_active' => '1', 'is_super_admin' => $owner];

        $this->actingAs($admin)->put($url($admin), $form($admin, '1'))->assertNotFound();   // nobody gives it to themselves
        $this->assertFalse($admin->fresh()->is_super_admin);

        $this->actingAs($root)->get(route('admin.companies.show', $admin->company))->assertOk()->assertSee('name="is_super_admin"', false);
        $this->put($url($admin), $form($admin, '1'))->assertSessionHasNoErrors();
        $this->assertTrue($admin->fresh()->is_super_admin);
        $this->assertSame(1, LoginLog::withoutGlobalScopes()->where('event', 'owner_granted')->where('email', $admin->email)->count());
        $this->put($url($root), $form($root, '0'))->assertSessionHasNoErrors();
        $this->assertTrue($root->fresh()->is_super_admin, 'an owner cannot drop their own ownership');
    }
}
