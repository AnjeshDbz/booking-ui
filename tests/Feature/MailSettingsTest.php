<?php

namespace Tests\Feature;

use App\Mail\AppointmentNotification;
use App\Models\Setting;
use App\Models\User;
use App\Support\MailSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class MailSettingsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::first()->update(['business_name' => 'In A Swank Way!', 'business_email' => 'studio@example.com']);
        $this->admin = User::factory()->create();
    }

    private function smtp(array $over = []): array
    {
        return array_merge([
            'mail_enabled' => '1',
            'mail_host' => 'smtp.hostinger.com',
            'mail_port' => '465',
            'mail_encryption' => 'ssl',
            'mail_username' => 'bookings@inaswankway.com',
            'mail_password' => 'mailbox-pass-123',
            'mail_from_address' => 'bookings@inaswankway.com',
            'mail_from_name' => 'In A Swank Way!',
        ], $over);
    }

    public function test_settings_page_shows_smtp_form_and_section_menu(): void
    {
        $this->actingAs($this->admin)->get('/admin/settings')->assertOk()
            ->assertSee('Email (SMTP)')->assertSee('SMTP server')->assertSee('Quick setup')->assertSee('Hostinger')
            ->assertSee('href="#email"', false)->assertSee('href="#payment"', false);
    }

    public function test_saving_smtp_stores_encrypted_password_and_applies_config(): void
    {
        $this->actingAs($this->admin)->post('/admin/settings/mail', $this->smtp())->assertSessionHasNoErrors();

        $raw = DB::table('settings')->value('mail_password');
        $this->assertStringNotContainsString('mailbox-pass-123', $raw);
        $this->assertSame('mailbox-pass-123', Setting::first()->mail_password);

        MailSettings::apply();
        $this->assertSame('smtp', config('mail.default'));
        $this->assertSame('smtp.hostinger.com', config('mail.mailers.smtp.host'));
        $this->assertSame(465, config('mail.mailers.smtp.port'));
        $this->assertSame('smtps', config('mail.mailers.smtp.scheme'));
        $this->assertSame('mailbox-pass-123', config('mail.mailers.smtp.password'));
        $this->assertSame('bookings@inaswankway.com', config('mail.from.address'));

        // Password is never echoed back to the page.
        $this->actingAs($this->admin)->get('/admin/settings')->assertDontSee('mailbox-pass-123')->assertSee('Saved. Leave blank to keep');
    }

    public function test_blank_password_keeps_saved_one_and_tls_uses_starttls(): void
    {
        $this->actingAs($this->admin);
        $this->post('/admin/settings/mail', $this->smtp());
        $this->post('/admin/settings/mail', $this->smtp(['mail_password' => '', 'mail_host' => 'smtp.gmail.com', 'mail_port' => '587', 'mail_encryption' => 'tls']))
            ->assertSessionHasNoErrors();

        $this->assertSame('mailbox-pass-123', Setting::first()->mail_password);
        MailSettings::apply();
        $this->assertSame('smtp', config('mail.mailers.smtp.scheme'));
        $this->assertSame(587, config('mail.mailers.smtp.port'));
    }

    public function test_validation_when_enabled(): void
    {
        $this->actingAs($this->admin)->post('/admin/settings/mail', ['mail_enabled' => '1'])
            ->assertSessionHasErrors(['mail_host', 'mail_port', 'mail_from_address']);
        $this->post('/admin/settings/mail', $this->smtp(['mail_host' => 'https://smtp.x.com/']))->assertSessionHasErrors('mail_host');
        // Off: nothing required.
        $this->post('/admin/settings/mail', ['mail_enabled' => '0'])->assertSessionHasNoErrors();
    }

    public function test_switching_off_falls_back_to_env(): void
    {
        $this->actingAs($this->admin)->post('/admin/settings/mail', $this->smtp(['mail_enabled' => '0']));
        $before = config('mail.default');
        MailSettings::apply();
        $this->assertSame($before, config('mail.default'));
        $this->assertFalse(MailSettings::active());
    }

    public function test_clear_password(): void
    {
        $this->actingAs($this->admin);
        $this->post('/admin/settings/mail', $this->smtp());
        $this->post('/admin/settings/mail', $this->smtp(['mail_password' => '', 'clear_mail_password' => '1']));
        $this->assertNull(Setting::first()->mail_password);
    }

    public function test_send_test_email_to_any_address(): void
    {
        Mail::fake();
        $this->actingAs($this->admin)->postJson('/admin/settings/mail/test', ['to' => 'someone@example.com'])->assertOk()->assertJson(['ok' => true]);
        Mail::assertSent(AppointmentNotification::class, fn ($m) => $m->hasTo('someone@example.com'));
        $this->postJson('/admin/settings/mail/test', ['to' => 'not-an-email'])->assertStatus(422);
    }
}
