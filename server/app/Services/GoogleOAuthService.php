<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use GuzzleHttp\Exception\ClientException;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;

class GoogleOAuthService
{
    public function __construct(
        private RoleService $roleService,
        private StudentRegistrationService $studentRegistrationService,
        private AuthSessionService $authSessionService
    ) {
    }

    public function redirectToGoogle(Request $request, string $frontendUrl): RedirectResponse
    {
        $request->session()->put('google_frontend_redirect', $frontendUrl);
        $request->session()->put(
            'google_register_student',
            $request->query('intent') === 'register'
        );

        return $this->googleProvider()->redirect();
    }

    public function resolveFrontendRedirectUrl(Request $request, string $frontendUrl): string
    {
        $requestedUrl = $request->query('redirect_url');
        if (!$requestedUrl) {
            return rtrim($frontendUrl, '/') . '/auth/callback';
        }

        $requested = parse_url($requestedUrl);
        $configured = parse_url($frontendUrl);
        if (!$requested || !$configured) {
            abort(400, 'Địa chỉ chuyển hướng không hợp lệ');
        }

        $requestedPort = $requested['port'] ?? (($requested['scheme'] ?? null) === 'https' ? 443 : 80);
        $configuredPort = $configured['port'] ?? (($configured['scheme'] ?? null) === 'https' ? 443 : 80);
        if (strtolower((string) ($requested['host'] ?? '')) !== strtolower((string) ($configured['host'] ?? ''))
            || strtolower((string) ($requested['scheme'] ?? '')) !== strtolower((string) ($configured['scheme'] ?? ''))
            || $requestedPort !== $configuredPort
            || ($requested['path'] ?? '/') !== '/auth/callback'
            || isset($requested['user'])
            || isset($requested['pass'])
            || isset($requested['query'])
            || isset($requested['fragment'])) {
            abort(400, 'Địa chỉ chuyển hướng không hợp lệ');
        }

        return $requestedUrl;
    }

    public function handleGoogleCallback(): array
    {
        $registerStudent = (bool) request()->session()->pull('google_register_student', false);
        $oauthError = request()->query('error');
        if ($oauthError) {
            // throw new HttpException(400, 'Google sign-in was cancelled or failed');
            return ['error' => 'google_auth_error'];
        }

        if (!request()->filled('code')) {
            // throw new HttpException(400, 'Google authorization code is missing. Start with /auth/google/redirect');
            return ['error' => 'google_auth_error'];
        }

        try {
            $googleUser = $this->googleProvider()->user();
        } catch (ClientException $exception) {
            // throw new HttpException(400, 'Google authorization code is invalid or expired');
            return ['error' => 'google_auth_error'];
        }

        $email = $googleUser->getEmail();
        if (!$email) {
            return ['error' => 'unauthorized_domain'];
        }

        $verifiedEmail = filter_var(
            $googleUser->getRaw()['verified_email'] ?? false,
            FILTER_VALIDATE_BOOLEAN
        );
        if (!$verifiedEmail) {
            return ['error' => 'email_not_verified'];
        }

        $email = mb_strtolower(trim($email));
        $googleId = $googleUser->getId();
        if (!$googleId) {
            return ['error' => 'google_auth_error'];
        }

        // Google's subject ID is stable; an email address may change or be
        // reassigned. Never let a different Google account enter a linked user.
        $user = User::query()->where('ggid', $googleId)->first();
        if (!$user) {
            $user = User::query()->where('email', $email)->first();
            if ($user && $user->ggid && $user->ggid !== $googleId) {
                return ['error' => 'google_account_mismatch'];
            }

            // Google is authoritative for Gmail and verified Workspace email.
            // A verified third-party email alone is insufficient for linking.
            $hostedDomain = trim((string) ($googleUser->getRaw()['hd'] ?? ''));
            $googleOwnsEmail = str_ends_with($email, '@gmail.com') || $hostedDomain !== '';
            if (!$googleOwnsEmail) {
                return ['error' => 'google_email_not_authoritative'];
            }
        }

        if (!$user && $registerStudent) {
            try {
                $user = $this->studentRegistrationService->createFromGoogle(
                    $email,
                    $googleUser->getName(),
                    $googleId
                );
            } catch (HttpException) {
                return ['error' => 'google_auth_error'];
            }
        }

        if (!$user) {
            return ['error' => 'unauthorized_domain'];
        }

        if ($user->ggid && $user->ggid !== $googleId) {
            return ['error' => 'google_account_mismatch'];
        }

        if ($user->is_locked || $user->is_deleted) {
            return ['error' => 'account_inactive'];
        }

        if (!$user->ggid && $googleId) {
            $user->ggid = $googleId;
        }

        if (!$user->email_verified_at) {
            $user->email_verified_at = now();
        }
        $user->save();
        $user->refresh();

        $session = $this->authSessionService->issueForUser($user, request());

        return [
            'access_token' => $session['access_token'],
            'refresh_token' => $session['refresh_token'],
            'token_type' => 'bearer',
            'me' => $user,
            'role' => $user->role_id
                ? $this->roleService->getRoleDetailById($user->role_id)
                : null,
        ];
    }

    private function googleProvider(): GoogleProvider
    {
        /** @var GoogleProvider $provider */
        $provider = Socialite::driver('google');

        return $provider;
    }
}
