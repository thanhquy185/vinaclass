<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\AuthSession;
use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class OwnProfileFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_email_reset_from_profile_keeps_current_session_and_revokes_other_sessions(): void
    {
        config(['jwt.secret' => 'own-profile-reset-test-secret']);
        $role = Role::query()->firstOrCreate(['code' => 'ADMIN'], ['role_name' => 'admin']);
        $user = User::query()->create([
            'username' => 'reset-profile-admin',
            'email' => 'reset-profile-admin@example.edu',
            'password' => 'OldAdminPass123',
            'role_id' => $role->id,
        ]);
        $sessions = app(AuthSessionService::class);
        $currentToken = $sessions->issueForUser($user, Request::create('/api/me', 'GET'))['access_token'];
        $sessions->issueForUser($user, Request::create('/api/me', 'GET'));
        $this->withToken($currentToken);

        $code = null;
        Mail::shouldReceive('raw')->once()->andReturnUsing(function (string $body) use (&$code): void {
            preg_match('/là: (\d{6})/', $body, $matches);
            $code = $matches[1] ?? null;
        });
        $challenge = $this->postJson('/api/auth/otp/forgot-password', [
            'email' => $user->email,
        ])->assertOk()->json('data');
        $verificationToken = $this->postJson('/api/auth/otp/verify', [
            'public_id' => $challenge['publicId'],
            'code' => $code,
        ])->assertOk()->json('data.verificationToken');

        $this->postJson('/api/users/me/profile/reset-password', [
            'public_id' => $challenge['publicId'],
            'verification_token' => $verificationToken,
            'new_password' => 'NewAdminPass123',
            'new_password_confirmation' => 'NewAdminPass123',
        ])->assertOk();

        $this->assertTrue(Hash::check('NewAdminPass123', $user->fresh()->password));
        $this->assertSame(1, AuthSession::query()
            ->where('user_id', $user->id)->whereNull('revoked_at')->count());
        $this->getJson('/api/me')->assertOk();
    }

    public function test_profile_reset_rejects_otp_for_another_account(): void
    {
        config(['jwt.secret' => 'own-profile-reset-test-secret']);
        $role = Role::query()->firstOrCreate(['code' => 'ADMIN'], ['role_name' => 'admin']);
        $actor = User::query()->create([
            'username' => 'reset-actor',
            'email' => 'reset-actor@example.edu',
            'password' => 'ActorPass123',
            'role_id' => $role->id,
        ]);
        $other = User::query()->create([
            'username' => 'reset-other',
            'email' => 'reset-other@example.edu',
            'password' => 'OtherPass123',
            'role_id' => $role->id,
        ]);
        $this->withToken(app(AuthSessionService::class)->issueForUser(
            $actor,
            Request::create('/api/me', 'GET')
        )['access_token']);

        $code = null;
        Mail::shouldReceive('raw')->once()->andReturnUsing(function (string $body) use (&$code): void {
            preg_match('/là: (\d{6})/', $body, $matches);
            $code = $matches[1] ?? null;
        });
        $challenge = $this->postJson('/api/auth/otp/forgot-password', [
            'email' => $other->email,
        ])->assertOk()->json('data');
        $verificationToken = $this->postJson('/api/auth/otp/verify', [
            'public_id' => $challenge['publicId'],
            'code' => $code,
        ])->assertOk()->json('data.verificationToken');

        $this->postJson('/api/users/me/profile/reset-password', [
            'public_id' => $challenge['publicId'],
            'verification_token' => $verificationToken,
            'new_password' => 'UnexpectedPass123',
            'new_password_confirmation' => 'UnexpectedPass123',
        ])->assertStatus(422);

        $this->assertTrue(Hash::check('OtherPass123', $other->fresh()->password));
        $this->getJson('/api/me')->assertOk();
    }

    public function test_user_can_update_profile_and_attach_uploaded_avatar(): void
    {
        config([
            'jwt.secret' => 'own-profile-test-secret',
            'services.cloudinary.cloud_name' => 'test-cloud',
            'services.cloudinary.api_key' => 'test-key',
            'services.cloudinary.api_secret' => 'test-secret',
        ]);
        $role = Role::query()->firstOrCreate(['code' => 'ADMIN'], ['role_name' => 'admin']);
        $user = User::query()->create([
            'username' => 'profile-admin',
            'email' => 'profile-admin@example.edu',
            'password' => 'AdminPass123',
            'role_id' => $role->id,
        ]);
        $token = app(AuthSessionService::class)->issueForUser(
            $user,
            Request::create('/api/users/me/profile', 'PUT')
        )['access_token'];
        $this->withToken($token);

        $this->putJson('/api/users/me/profile', [
            'profile' => [
                'full_name' => 'Updated Admin',
                'phone' => '0901234567',
                'date_of_birth' => '2000-01-01',
                'is_female' => false,
            ],
        ])->assertOk()
            ->assertJsonPath('data.profile.fullName', 'Updated Admin')
            ->assertJsonPath('data.profile.isFemale', false);

        $this->assertDatabaseHas('user_profiles', [
            'user_id' => $user->id,
            'full_name' => 'Updated Admin',
            'phone' => '0901234567',
            'is_female' => false,
        ]);

        $avatarUrl = 'https://res.cloudinary.com/test-cloud/image/upload/avatar.png';
        Http::fake(['api.cloudinary.com/*' => Http::response(['secure_url' => $avatarUrl])]);
        $upload = $this->post('/api/users/me/profile/avatar', [
            'avatar' => UploadedFile::fake()->image('avatar.png'),
        ])->assertOk();
        $this->assertSame($avatarUrl, $upload->json('data.avatarUrl'));

        $this->putJson('/api/users/me/profile', [
            'profile' => [
                'full_name' => 'Updated Admin',
                'is_female' => false,
                'avatar_url' => $avatarUrl,
            ],
        ])->assertOk()
            ->assertJsonPath('data.profile.avatarUrl', $avatarUrl);
    }
}
