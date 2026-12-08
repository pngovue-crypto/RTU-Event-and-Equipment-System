<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class PasswordResetMailFailureTest extends TestCase
{
    use RefreshDatabase;

    public function test_mail_transport_failure_is_reported_without_persisting_an_unusable_code(): void
    {
        $user = User::factory()->create();
        Notification::shouldReceive('send')
            ->once()
            ->andThrow(new TransportException('The diagnostic transport failure.'));

        $this->post(route('password.email'), ['email' => $user->email])
            ->assertRedirect()
            ->assertSessionHasErrors([
                'email' => 'We could not send the verification code. Check the email service settings or try again later.',
            ]);

        $this->assertDatabaseMissing('password_reset_codes', [
            'email' => mb_strtolower($user->email),
        ]);
    }
}
