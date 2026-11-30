<?php

namespace App\Tests\Functional;

final class AuthenticationTest extends ApiTestCase
{
    public function testRegistrationIsPublicAndIgnoresRoles(): void
    {
        $data = $this->request('POST', '/api/users', [
            'email' => 'user@example.com',
            'plainPassword' => self::PASSWORD,
            'roles' => ['ROLE_ADMIN'],
        ]);

        $this->assertResponseStatusCodeSame(201);
        $this->assertSame(['ROLE_USER'], $data['roles']);
        $this->assertArrayNotHasKey('password', $data);
        $this->assertArrayNotHasKey('plainPassword', $data);
    }

    public function testRegistrationValidatesInput(): void
    {
        $this->request('POST', '/api/users', ['email' => 'user@example.com', 'plainPassword' => 'short']);
        $this->assertResponseStatusCodeSame(422);

        $this->request('POST', '/api/users', ['email' => 'not-an-email', 'plainPassword' => self::PASSWORD]);
        $this->assertResponseStatusCodeSame(422);

        $this->register();
        $this->request('POST', '/api/users', ['email' => 'user@example.com', 'plainPassword' => self::PASSWORD]);
        $this->assertResponseStatusCodeSame(422);
    }

    public function testLoginReturnsTokens(): void
    {
        $this->register();

        $data = $this->login();

        $this->assertNotEmpty($data['token']);
        $this->assertNotEmpty($data['refresh_token']);
    }

    public function testLoginWithWrongPasswordIsRejected(): void
    {
        $this->register();

        $this->request('POST', '/auth/login', ['email' => 'user@example.com', 'password' => 'wrong-password']);

        $this->assertResponseStatusCodeSame(401);
    }

    public function testApiRequiresAToken(): void
    {
        $this->register();

        $this->request('GET', '/api/users/1');
        $this->assertResponseStatusCodeSame(401);

        $this->request('GET', '/api/users/1', token: 'invalid.jwt.token');
        $this->assertResponseStatusCodeSame(401);
    }

    public function testUserCanReadOnlyThemselves(): void
    {
        $this->register();
        $this->register('other@example.com');
        $token = $this->login()['token'];

        $data = $this->request('GET', '/api/users/1', token: $token);
        $this->assertResponseIsSuccessful();
        $this->assertSame('user@example.com', $data['email']);

        $this->request('GET', '/api/users/2', token: $token);
        $this->assertResponseStatusCodeSame(403);

        $this->request('GET', '/api/users', token: $token);
        $this->assertResponseStatusCodeSame(403);
    }

    public function testRefreshIssuesNewTokensAndRotatesRefreshToken(): void
    {
        $this->register();
        $tokens = $this->login();

        $refreshed = $this->request('POST', '/auth/refresh', ['refresh_token' => $tokens['refresh_token']]);
        $this->assertResponseIsSuccessful();
        $this->assertNotEmpty($refreshed['token']);
        $this->assertNotSame($tokens['refresh_token'], $refreshed['refresh_token']);

        $this->request('POST', '/auth/refresh', ['refresh_token' => $tokens['refresh_token']]);
        $this->assertResponseStatusCodeSame(401);

        $this->request('GET', '/api/users/1', token: $refreshed['token']);
        $this->assertResponseIsSuccessful();
    }
}
