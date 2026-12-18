<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DeployCommandsTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_admin_command(): void
    {
        $this->artisan('app:create-admin', ['--email' => 'owner@example.com', '--name' => 'Owner'])
            ->expectsQuestion('Password (min 10 characters, letters and numbers)', 'StudioOwner2027')
            ->expectsQuestion('Repeat password', 'StudioOwner2027')
            ->assertSuccessful();

        $u = User::where('email', 'owner@example.com')->firstOrFail();
        $this->assertTrue($u->isAdmin());
        $this->assertTrue(Hash::check('StudioOwner2027', $u->password));
    }

    public function test_create_admin_rejects_weak_password(): void
    {
        $this->artisan('app:create-admin', ['--email' => 'owner@example.com', '--name' => 'Owner'])
            ->expectsQuestion('Password (min 10 characters, letters and numbers)', 'password')
            ->expectsQuestion('Repeat password', 'password')
            ->assertFailed();
        $this->assertSame(0, User::count());
    }
}
