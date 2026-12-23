<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Hash;

class AuthTest extends ApiTestCase
{
    private function registration(): array
    {
        return [
            'first_name' => 'Ann',
            'last_name' => 'Lee',
            'email' => 'ann@example.com',
            'password' => 'secret',
            'password_confirm' => 'secret',
        ];
    }

    public function test_register_sets_role_from_path()
    {
        $this->postJson('api/admin/register', $this->registration())
            ->assertStatus(201)
            ->assertJsonMissing(['password'])
            ->assertJson(['email' => 'ann@example.com', 'is_admin' => 1]);

        $this->postJson('api/ambassador/register', ['email' => 'bob@example.com'] + $this->registration())
            ->assertStatus(201)
            ->assertJson(['is_admin' => 0]);
    }

    public function test_register_validates_input()
    {
        $this->postJson('api/admin/register', ['password_confirm' => 'other'] + $this->registration())
            ->assertStatus(422)
            ->assertJsonValidationErrors('password_confirm');
    }

    public function test_login_cookie_authenticates_following_requests()
    {
        $user = $this->makeUser(true, ['password' => Hash::make('secret')]);

        $response = $this->postJson('api/admin/login', ['email' => $user->email, 'password' => 'secret'])
            ->assertStatus(200)
            ->assertExactJson(['message' => 'success']);

        $jwt = $response->headers->getCookies()[0];
        $this->assertSame('jwt', $jwt->getName());

        $this->withCredentials()
            ->withUnencryptedCookie('jwt', $jwt->getValue())
            ->getJson('api/admin/user')
            ->assertStatus(200)
            ->assertExactJson([
                'id' => $user->id,
                'first_name' => $user->first_name,
                'last_name' => $user->last_name,
                'email' => $user->email,
            ]);
    }

    public function test_login_rejects_bad_credentials_and_wrong_role()
    {
        $user = $this->makeUser(false, ['password' => Hash::make('secret')]);

        $this->postJson('api/ambassador/login', ['email' => $user->email, 'password' => 'nope'])
            ->assertStatus(401)
            ->assertExactJson(['error' => 'invalid credentials']);

        $this->postJson('api/admin/login', ['email' => $user->email, 'password' => 'secret'])
            ->assertStatus(401)
            ->assertExactJson(['error' => 'Access Denied!']);
    }

    public function test_guest_is_rejected()
    {
        $this->getJson('api/admin/user')->assertStatus(401);
    }

    public function test_token_scope_is_enforced()
    {
        $this->actingWithToken($this->makeUser(), 'ambassador')
            ->getJson('api/admin/ambassadors')
            ->assertStatus(401);
    }

    public function test_profile_and_password_updates()
    {
        $user = $this->makeUser();
        $this->actingWithToken($user, 'ambassador');

        $this->putJson('api/ambassador/users/info', ['first_name' => 'New', 'email' => 'new@example.com'])
            ->assertStatus(202)
            ->assertJson(['first_name' => 'New', 'email' => 'new@example.com']);

        $this->putJson('api/ambassador/users/password', ['password' => 'changed', 'password_confirm' => 'changed'])
            ->assertStatus(202);

        $this->assertTrue(Hash::check('changed', User::find($user->id)->password));
    }

    public function test_logout_clears_cookie()
    {
        $response = $this->actingWithToken($this->makeUser(), 'ambassador')
            ->postJson('api/ambassador/logout')
            ->assertStatus(200);

        $this->assertTrue($response->headers->getCookies()[0]->isCleared());
    }
}
