<?php

namespace Tests\Feature;

use Tests\TestCase;

class PasswordResetCodeScreenTest extends TestCase
{
    public function test_verification_screen_renders_four_digit_code_inputs(): void
    {
        $response = $this->withSession([
            'password_reset_code_email' => 'user@example.com',
        ])->get(route('password.code'));

        $response->assertOk()
            ->assertSee('aria-label="Digit 1 of 4"', false)
            ->assertSee('aria-label="Digit 2 of 4"', false)
            ->assertSee('aria-label="Digit 3 of 4"', false)
            ->assertSee('aria-label="Digit 4 of 4"', false)
            ->assertSee('name="code"', false)
            ->assertSee('aria-label="Back to email entry"', false);

        $this->assertSame(4, substr_count($response->getContent(), 'data-code-digit'));
    }
}
