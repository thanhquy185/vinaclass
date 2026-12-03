<?php

namespace Tests\Feature;

use App\Models\AuthSession;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;
use Laravel\Socialite\Two\User as GoogleUser;
use Mockery;
use Tests\TestCase;

class GoogleOAuthFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'jwt.secret' => 'google-flow-test-secret',
            'app.frontend_url' => 'http://localhost:5174',
        ]);
    }

    public function test_new_gmail_account_can_register_as_student(): void
    {
        $this->mockGoogleUser('google-sub-1', 'new.student@gmail.com');

        $response = $this->withSession(['google_register_student' => true])
            ->get('/auth/google/callback?code=valid-code');

        $this->assertStringStartsWith('http://localhost:5174/auth/callback#token=', $response->headers->get('Location'));
        $user = User::query()->where('email', 'new.student@gmail.com')->firstOrFail();
        $this->assertSame('google-sub-1', $user->ggid);
        $this->assertTrue($user->hasRoleCode('STUDENT'));
        $this->assertSame(1, AuthSession::query()->where('user_id', $user->id)->count());
    }

    public function test_different_google_id_cannot_access_account_linked_to_same_email(): void
    {
        $user = User::query()->forceCreate([
            'username' => 'linked-student',
            'role_id' => Role::query()->where('code', 'STUDENT')->firstOrFail()->id,
            'email' => 'student@gmail.com',
            'password' => 'unused-password',
            'ggid' => 'original-google-sub',
            'is_locked' => false,
            'is_deleted' => false,
        ]);
        $this->mockGoogleUser('other-google-sub', 'student@gmail.com');

        $this->get('/auth/google/callback?code=valid-code')
            ->assertRedirect('http://localhost:5174/auth/callback?error=google_account_mismatch');

        $this->assertSame('original-google-sub', $user->fresh()->ggid);
        $this->assertSame(0, AuthSession::query()->where('user_id', $user->id)->count());
    }

    public function test_unlinked_third_party_email_is_not_automatically_trusted(): void
    {
        $this->mockGoogleUser('google-sub-3', 'student@example.com');

        $this->withSession(['google_register_student' => true])
            ->get('/auth/google/callback?code=valid-code')
            ->assertRedirect('http://localhost:5174/auth/callback?error=google_email_not_authoritative');

        $this->assertSame(0, User::query()->where('email', 'student@example.com')->count());
    }

    public function test_existing_google_subject_remains_valid_when_email_changes(): void
    {
        $user = User::query()->forceCreate([
            'username' => 'renamed-student',
            'role_id' => Role::query()->where('code', 'STUDENT')->firstOrFail()->id,
            'email' => 'old@gmail.com',
            'password' => 'unused-password',
            'ggid' => 'stable-google-sub',
            'is_locked' => false,
            'is_deleted' => false,
        ]);
        $this->mockGoogleUser('stable-google-sub', 'new@gmail.com');

        $response = $this->get('/auth/google/callback?code=valid-code');

        $this->assertStringStartsWith('http://localhost:5174/auth/callback#token=', $response->headers->get('Location'));
        $this->assertSame(1, AuthSession::query()->where('user_id', $user->id)->count());
        $this->assertSame('old@gmail.com', $user->fresh()->email);
    }

    public function test_verified_workspace_email_can_register(): void
    {
        $this->mockGoogleUser('workspace-sub', 'student@school.edu', 'school.edu');

        $response = $this->withSession(['google_register_student' => true])
            ->get('/auth/google/callback?code=valid-code');

        $this->assertStringStartsWith('http://localhost:5174/auth/callback#token=', $response->headers->get('Location'));
        $this->assertSame('workspace-sub', User::query()->where('email', 'student@school.edu')->firstOrFail()->ggid);
    }

    private function mockGoogleUser(string $id, string $email, ?string $hostedDomain = null): void
    {
        $googleUser = (new GoogleUser())->setRaw([
            'id' => $id,
            'email' => $email,
            'name' => 'Google Student',
            'verified_email' => true,
            'hd' => $hostedDomain,
        ])->map([
            'id' => $id,
            'email' => $email,
            'name' => 'Google Student',
        ]);

        $provider = Mockery::mock(GoogleProvider::class);
        $provider->shouldReceive('user')->once()->andReturn($googleUser);
        Socialite::shouldReceive('driver')->with('google')->once()->andReturn($provider);
    }
}
