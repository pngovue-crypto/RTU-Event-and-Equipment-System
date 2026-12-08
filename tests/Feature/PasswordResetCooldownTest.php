<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\PasswordResetCodeNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PasswordResetCooldownTest extends TestCase
{
    use RefreshDatabase;

    public function test_password_reset_email_preview_starts_with_the_copy_ready_code(): void
    {
        $previewText = 'Your 4-digit RTU password reset code: 4827';
        $message = new class
        {
            public function embed(string $path): string
            {
                return 'cid:rtu-logo';
            }
        };
        $emailData = [
            'code' => '4827',
            'name' => 'Test User',
            'expiresInMinutes' => 10,
            'message' => $message,
        ];
        $html = view('emails.password-reset-code', $emailData)->render();
        $text = view('emails.password-reset-code-text', $emailData)->render();

        $this->assertStringContainsString($previewText, $html);
        $this->assertStringContainsString($previewText, $text);
        $this->assertStringContainsString('src="cid:rtu-logo"', $html);
        $this->assertStringContainsString('alt="Rizal Technological University seal"', $html);
        $this->assertTrue(strpos($html, $previewText) < strpos($html, 'Rizal Technological University'));
        $this->assertSame($previewText, trim(strtok($text, "\r\n")));
    }

    public function test_request_within_the_cooldown_reports_the_remaining_seconds(): void
    {
        $this->freezeTime();
        $user = User::factory()->create();
        $this->createExistingCode($user, now()->subSeconds(30));
        Notification::fake();

        $this->post(route('password.email'), ['email' => $user->email])
            ->assertRedirect()
            ->assertSessionHasErrors([
                'email' => 'Please wait 30 seconds before requesting another code.',
            ]);

        Notification::assertNothingSent();
    }

    public function test_request_after_the_cooldown_sends_and_replaces_the_existing_code(): void
    {
        $this->freezeTime();
        $user = User::factory()->create();
        $this->createExistingCode($user, now()->subMinutes(48));
        Notification::fake();

        $this->post(route('password.email'), ['email' => $user->email])
            ->assertRedirect(route('password.code'))
            ->assertSessionHas('status', 'A 4-digit verification code was sent to your email address.');

        Notification::assertSentTo($user, PasswordResetCodeNotification::class);
        $storedCode = DB::table('password_reset_codes')->where('email', mb_strtolower($user->email))->firstOrFail();
        $this->assertSame(now()->getTimestamp(), Carbon::parse($storedCode->created_at)->getTimestamp());
    }

    private function createExistingCode(User $user, Carbon $createdAt): void
    {
        DB::table('password_reset_codes')->insert([
            'email' => mb_strtolower($user->email),
            'code_hash' => Hash::make('1234'),
            'expires_at' => $createdAt->copy()->addMinutes(10),
            'attempts' => 0,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
    }
}
