<?php

namespace Tests\Feature;

use App\Models\AccountRegistrationToken;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class AccountRegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_eligible_roster_user_can_set_a_password_and_sign_in_without_email(): void
    {
        $user = $this->rosterUser(['email' => null]);
        Notification::fake();

        $this->postJson(route('registration.check'), ['employee_id' => 'EMP-001'])
            ->assertOk()
            ->assertJsonPath('message', 'ID verified. You can now set your password.')
            ->assertDontSee('staff@example.edu');

        $this->post(route('registration.store'), [
            'employee_id' => 'EMP-001',
            'password' => 'NewA1!xx',
            'password_confirmation' => 'NewA1!xx',
        ])->assertRedirect(route('login'))
            ->assertSessionHas('status', 'Account setup is complete. You can now sign in with your Account ID and password.');

        $user->refresh();
        $this->assertTrue(Hash::check('NewA1!xx', $user->password));
        $this->assertNull($user->email_verified_at);
        $this->assertFalse($user->registration_eligible);
        $this->assertFalse($user->must_change_password);
        $this->assertSame('staff', $user->role);
        $this->assertDatabaseMissing('account_registration_tokens', ['user_id' => $user->id]);
        Notification::assertNothingSent();

        $this->post(route('login.store'), [
            'username' => $user->account_id,
            'password' => 'NewA1!xx',
        ])->assertRedirect(route('staff.dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_unknown_and_ineligible_ids_are_rejected_without_disclosing_roster_details(): void
    {
        $user = $this->rosterUser();
        $user->forceFill(['registration_eligible' => false])->save();
        Notification::fake();
        $noMatchMessage = 'No roster account matches this ID number. Check it or contact the administrator.';
        $alreadyRegisteredMessage = 'This account is already registered. Please sign in or contact the administrator.';

        $this->postJson(route('registration.check'), ['employee_id' => 'UNKNOWN-001'])
            ->assertUnprocessable()
            ->assertJsonPath('message', $noMatchMessage);

        $this->from(route('registration.create'))
            ->post(route('registration.store'), [
                'employee_id' => 'EMP-001',
                'password' => 'NewStrongPassword!123',
                'password_confirmation' => 'NewStrongPassword!123',
            ])
            ->assertRedirect(route('registration.create'))
            ->assertSessionHasErrors(['employee_id' => $alreadyRegisteredMessage]);

        $this->assertFalse($user->fresh()->registration_eligible);
        $this->assertDatabaseCount('account_registration_tokens', 0);
        Notification::assertNothingSent();
    }

    public function test_signup_rejects_passwords_that_do_not_meet_the_complexity_policy(): void
    {
        $user = $this->rosterUser();
        $originalPasswordHash = $user->password;

        $this->from(route('registration.create'))
            ->post(route('registration.store'), [
                'employee_id' => 'EMP-001',
                'password' => 'WeakPassword!AA',
                'password_confirmation' => 'WeakPassword!AA',
            ])
            ->assertRedirect(route('registration.create'))
            ->assertSessionHasErrors('password');

        $this->assertSame($originalPasswordHash, $user->fresh()->password);
        $this->assertTrue($user->fresh()->registration_eligible);
    }

    public function test_signup_requires_a_matching_password_confirmation(): void
    {
        $user = $this->rosterUser();

        $this->from(route('registration.create'))
            ->post(route('registration.store'), [
                'employee_id' => 'EMP-001',
                'password' => 'NewStrongPassword!123',
                'password_confirmation' => 'DifferentPassword!123',
            ])
            ->assertRedirect(route('registration.create'))
            ->assertSessionHasErrors('password');

        $this->assertTrue($user->fresh()->registration_eligible);
    }

    public function test_signup_page_shows_id_verification_and_password_setup_without_email_fields(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee(route('registration.create'));

        $response = $this->get(route('registration.create'));

        $response
            ->assertOk()
            ->assertSee('Account ID')
            ->assertSee('Verify ID and Continue')
            ->assertSee('Finish Account Setup')
            ->assertSee('No email link is needed.')
            ->assertSee('data-check-url', false)
            ->assertSee('data-registration-submit', false)
            ->assertDontSee('name="email"', false)
            ->assertDontSee('Send Verification Link');

        $this->assertMatchesRegularExpression('/data-registration-submit\s+hidden/', (string) $response->getContent());
    }

    public function test_deactivated_roster_accounts_get_a_specific_signup_message(): void
    {
        $user = $this->rosterUser([
            'account_status' => 'deactivated',
            'status' => 'inactive',
        ]);

        $this->postJson(route('registration.check'), ['employee_id' => $user->account_id])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'This account has been deactivated. Please contact the administrator.');

        $this->from(route('registration.create'))
            ->post(route('registration.store'), [
                'employee_id' => $user->account_id,
                'password' => 'NewA1!xx',
                'password_confirmation' => 'NewA1!xx',
            ])
            ->assertRedirect(route('registration.create'))
            ->assertSessionHasErrors([
                'employee_id' => 'This account has been deactivated. Please contact the administrator.',
            ]);
    }

    public function test_direct_signup_revokes_any_outstanding_legacy_verification_link(): void
    {
        $user = $this->rosterUser();
        $token = 'previous-verification-token';
        AccountRegistrationToken::create([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $token),
            'email' => mb_strtolower($user->email),
            'expires_at' => now()->addMinutes(30),
        ]);
        $verificationUrl = URL::temporarySignedRoute(
            'registration.verify',
            now()->addMinutes(30),
            ['user' => $user->id, 'token' => $token],
        );

        $this->post(route('registration.store'), [
            'employee_id' => 'EMP-001',
            'password' => 'NewStrongPassword!123',
            'password_confirmation' => 'NewStrongPassword!123',
        ])->assertRedirect(route('login'));

        $this->assertDatabaseMissing('account_registration_tokens', ['user_id' => $user->id]);
        $this->get($verificationUrl)->assertRedirect(route('login'));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function rosterUser(array $overrides = []): User
    {
        $this->seed();
        $role = Role::where('slug', 'staff')->firstOrFail();

        return User::factory()->create([
            'account_id' => 'EMP-001',
            'employee_id' => 'EMP-001',
            'username' => 'staff001',
            'email' => 'staff@example.edu',
            'role' => 'staff',
            'role_id' => $role->id,
            'status' => 'active',
            'account_status' => 'active',
            'email_verified_at' => null,
            'registration_eligible' => true,
            'must_change_password' => true,
            ...$overrides,
        ]);
    }
}
