<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PasswordResetFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_manager_and_statistician_can_reset_their_passwords_with_the_frontend_link(): void
    {
        config(['mail.default' => 'array', 'app.frontend_url' => 'http://localhost:3000/']);
        $transport = Mail::mailer('array')->getSymfonyTransport();
        $forgot = '/v1/auth/forgot-password';
        $reset = '/v1/auth/reset-password';

        foreach (['Port Manager' => 'Manager', 'Statistician' => 'Statistician'] as $role => $name) {
            $transport->flush();
            $user = User::factory()->create(['email' => $name.'+QA@example.test']);
            $user->assignRole(Role::create(['name' => $role, 'guard_name' => 'web']));

            $request = ['email' => '  '.strtolower($user->email).'  '];
            $response = $this->postJson($forgot, $request)->assertOk();
            $this->postJson($forgot, $request)->assertOk()->assertExactJson($response->json());
            $this->postJson($forgot, ['email' => 'absent@example.test'])->assertOk()->assertExactJson($response->json());
            $this->assertCount(1, $transport->messages());

            $mail = $transport->messages()->sole()->getOriginalMessage();
            $this->assertSame($user->email, $mail->getTo()[0]->getAddress());
            $this->assertSame(1, preg_match('~href="(http://localhost:3000/reset-password\?[^"]+)"~', $mail->getHtmlBody(), $matches));
            parse_str(parse_url(html_entity_decode($matches[1]), PHP_URL_QUERY), $query);
            $this->assertSame($user->email, $query['email']);
            $this->assertNotEmpty($query['token']);

            $password = 'Temporary-QA-1';
            $payload = [...$query, 'password' => $password, 'password_confirmation' => $password];
            $this->postJson($reset, [...$payload, 'token' => 'invalid-token'])->assertBadRequest();
            $this->postJson($reset, $payload)->assertOk();
            $this->postJson($reset, $payload)->assertBadRequest();
            $this->postJson('/v1/auth/login', ['email' => $user->email, 'password' => $password])
                ->assertOk()->assertJsonPath('user.email', $user->email);
        }
    }
}
