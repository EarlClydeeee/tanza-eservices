<?php

use App\Contracts\SmsSender;
use App\Enums\Role;
use App\Models\Barangay;
use App\Models\Office;
use App\Models\User;
use App\Services\ContactVerifier;
use App\Services\TwoFactor;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use PragmaRX\Google2FA\Google2FA;

class SpySms implements SmsSender
{
    public array $sent = [];

    public function send(string $mobile, string $message): void
    {
        $this->sent[] = [$mobile, $message];
    }
}

beforeEach(function () {
    $this->sms = new SpySms;
    $this->app->instance(SmsSender::class, $this->sms);
    $this->form = ['first_name' => 'Ana', 'last_name' => 'Santos', 'email' => 'Ana@Example.com', 'mobile' => '+63 917 123 4567', 'password' => 'long-enough-1', 'birth_date' => '1990-01-15', 'barangay_id' => Barangay::value('id'), 'street' => '1 Test', 'channel' => 'sms', 'consent' => '1'];
});

it('registers a resident, who must confirm a code first', function () {
    $this->post('/register', $this->form + ['role' => 'admin'])->assertRedirect('/verify');
    $user = User::firstWhere('email', 'ana@example.com');
    expect($user->role)->toBe(Role::Resident)->and($user->mobile)->toBe('09171234567')->and($user->resident->consent_version)->toBe(config('tanza.privacy_version'))->and($user->resident->verified_at)->toBeNull();
    $this->get('/my')->assertRedirect('/verify');
    preg_match('/\d{6}/', $this->sms->sent[0][1], $code);
    $this->post('/verify', ['code' => $code[0] === '000000' ? '111111' : '000000'])->assertSessionHasErrors('code');
    $this->post('/verify', ['code' => $code[0]])->assertRedirect('/my');
    expect($user->fresh()->mobile_verified_at)->not->toBeNull()->and($user->fresh()->email_verified_at)->toBeNull();
    $this->get('/my')->assertOk();
});

it('rejects bad registration details', function (array $change, string $field) {
    $this->post('/register', array_merge($this->form, $change))->assertSessionHasErrors($field);
    expect(User::count())->toBe(0);
})->with([[['consent' => null], 'consent'], [['mobile' => '12345'], 'mobile'], [['password' => 'short'], 'password'], [['birth_date' => '2999-01-01'], 'birth_date'], [['barangay_id' => 9999], 'barangay_id']]);

it('stops code guessing after five tries', function () {
    $this->post('/register', $this->form);
    preg_match('/\d{6}/', $this->sms->sent[0][1], $code);
    $user = User::firstWhere('email', 'ana@example.com');
    $verifier = app(ContactVerifier::class);
    $wrong = $code[0] === '000000' ? '111111' : '000000';
    foreach (range(1, 5) as $_) {
        expect($verifier->check($user, $wrong))->toBeFalse();
    }
    expect($verifier->check($user, $code[0]))->toBeFalse();
});

it('keeps resident and staff log in separate, and limits tries', function () {
    $resident = User::factory()->resident()->create();
    $staff = User::factory()->staffOf('tanza-id')->create();
    $this->post('/login', ['email' => $staff->email, 'password' => 'password'])->assertSessionHasErrors('email');
    $this->post('/staff/login', ['email' => $resident->email, 'password' => 'password'])->assertSessionHasErrors('email');
    $this->assertGuest();
    $this->post('/login', ['email' => strtoupper($resident->email), 'password' => 'password'])->assertRedirect('/my');
    $this->post('/logout');
    foreach (range(1, 5) as $_) {
        $this->post('/login', ['email' => $resident->email, 'password' => 'wrong']);
    }
    $this->post('/login', ['email' => $resident->email, 'password' => 'password'])->assertSessionHasErrors(['email' => 'Too many attempts. Try again in 1 minute.']);
    $this->assertGuest();
});

it('makes staff set up and use a two-step code that works once', function () {
    $staff = User::factory()->staffOf('tanza-id')->create();
    $this->get('/staff/two-step')->assertRedirect('/staff/login');
    $this->post('/staff/login', ['email' => $staff->email, 'password' => 'password'])->assertRedirect('/staff/two-step');
    $this->assertGuest();
    $secret = $staff->fresh()->two_factor_secret;
    expect($secret)->toBeNull();
    $this->get('/staff/two-step')->assertOk()->assertSee('Set up two-step');
    $secret = $staff->fresh()->two_factor_secret;
    expect(DB::table('users')->where('id', $staff->id)->value('two_factor_secret'))->not->toContain($secret);
    $code = (new Google2FA)->getCurrentOtp($secret);
    $this->post('/staff/two-step', ['code' => $code])->assertRedirect('/staff');
    $this->assertAuthenticatedAs($staff);
    expect(app(TwoFactor::class)->check($staff->fresh(), $code))->toBeFalse();
    $this->get('/staff')->assertOk();
    $this->post('/logout');
    $this->post('/staff/login', ['email' => $staff->email, 'password' => 'password']);
    $this->get('/staff/two-step')->assertDontSee($secret);
});

it('resets a password, ends old sessions, and never reveals who has an account', function () {
    Notification::fake();
    $user = User::factory()->resident()->create();
    DB::table('sessions')->insert(['id' => 'old', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
    $this->post('/forgot-password', ['email' => 'nobody@example.com'])->assertSessionHas('sent')->assertSessionHasNoErrors();
    $this->post('/forgot-password', ['email' => $user->email])->assertSessionHas('sent');
    Notification::assertCount(1);
    Notification::assertSentTo($user, ResetPassword::class, function ($n) use ($user) {
        $this->get("/reset-password/{$n->token}?email={$user->email}")->assertOk();
        $data = ['token' => $n->token, 'email' => $user->email, 'password' => 'brand-new-pass', 'password_confirmation' => 'brand-new-pass'];
        $this->post('/reset-password', $data)->assertRedirect('/login');
        $this->post('/reset-password', $data)->assertSessionHasErrors('email');

        return true;
    });
    expect(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0);
    $this->post('/login', ['email' => $user->email, 'password' => 'brand-new-pass'])->assertRedirect('/my');
});

it('asks for a new ID check when a verified name changes', function () {
    $user = User::factory()->resident()->create();
    $profile = ['first_name' => 'Ana', 'last_name' => 'Santos', 'mobile' => '09171234567', 'birth_date' => '1990-01-15', 'barangay_id' => $user->resident->barangay_id, 'street' => 'New street'];
    actingAsUser($user)->put('/my/profile', $profile)->assertSessionHasNoErrors();
    expect($user->resident->fresh()->verified_at)->not->toBeNull()->and($user->resident->fresh()->street)->toBe('New street');
    $this->put('/my/profile', ['last_name' => 'Reyes'] + $profile);
    expect($user->resident->fresh()->verified_at)->toBeNull();
});

it('lets only the Tanza ID Office and administrators verify residents', function () {
    $resident = User::factory()->resident(verified: false)->create()->resident;
    $url = "/residents/{$resident->id}/verify";
    actingAsUser(User::factory()->staffOf('civil-registry')->create())->post($url, ['checked' => 1])->assertNotFound();
    actingAsUser(User::factory()->staffOf('tanza-id')->create())->post($url)->assertSessionHasErrors('checked');
    expect($resident->fresh()->verified_at)->toBeNull();
    $this->post($url, ['checked' => 1])->assertSessionHasNoErrors();
    expect($resident->fresh()->verified_at)->not->toBeNull();
});

it('manages staff accounts', function () {
    Notification::fake();
    $admin = User::factory()->admin()->create();
    $office = Office::value('id');
    actingAsUser($admin)->post('/admin/staff', ['name' => 'New', 'email' => 'new@example.com', 'role' => 'staff'])->assertSessionHasErrors('office_id');
    $this->post('/admin/staff', ['name' => 'New', 'email' => 'new@example.com', 'role' => 'resident', 'office_id' => $office])->assertSessionHasErrors('role');
    $this->post('/admin/staff', ['name' => 'New', 'email' => 'new@example.com', 'role' => 'staff', 'office_id' => $office])->assertSessionHasNoErrors();
    $new = User::firstWhere('email', 'new@example.com');
    Notification::assertSentTo($new, ResetPassword::class);
    app(TwoFactor::class)->ensureSecret($new);
    $this->post("/admin/staff/{$new->id}/reset");
    expect($new->fresh()->two_factor_secret)->toBeNull();
    $this->put("/admin/staff/{$new->id}", ['role' => 'treasury'])->assertSessionHasNoErrors();
    expect($new->fresh()->role)->toBe(Role::Treasury)->and($new->fresh()->is_active)->toBeFalse();
    $this->put("/admin/staff/{$admin->id}", ['role' => 'staff', 'office_id' => $office])->assertForbidden();
    $this->put('/admin/staff/'.User::factory()->resident()->create()->id, ['role' => 'admin'])->assertNotFound();
});

it('creates the first administrator from the command line', function () {
    Notification::fake();
    $this->artisan('tanza:admin', ['email' => 'boss@example.com', 'name' => 'Boss'])->assertSuccessful();
    $this->artisan('tanza:admin', ['email' => 'boss@example.com', 'name' => 'Boss'])->assertFailed();
    expect(User::sole()->role)->toBe(Role::Admin);
});
