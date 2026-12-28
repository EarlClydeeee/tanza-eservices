<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Announcement;
use App\Models\Barangay;
use App\Models\Bill;
use App\Models\Service;
use App\Models\User;
use App\Services\RequestWorkflow;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

/** Sample accounts and records for local use. Every password is "password". */
class DemoSeeder extends Seeder
{
    /** All sample staff share this two-step key. Add it to an authenticator app. */
    public const TWO_FACTOR_SECRET = 'TANZADEMOTANZADEMOTANZADEMOTANZA';

    public function run(RequestWorkflow $workflow): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Sample data must never be loaded in production.');
        }
        $this->call(DatabaseSeeder::class);

        $people = [];
        foreach ([['Juan', 'Dela Cruz', 'juan', 'Bagtas', true], ['Sample', 'Resident B', 'resident.b', 'Biga', false]] as [$first, $last, $email, $barangay, $verified]) {
            $user = User::firstOrCreate(['email' => "$email@example.com"], ['name' => "$first $last", 'mobile' => '09000000000', 'password' => 'password']);
            $user->forceFill(['email_verified_at' => now()])->save();
            $resident = $user->resident()->firstOrCreate([], ['first_name' => $first, 'last_name' => $last, 'birth_date' => '1990-01-15', 'barangay_id' => Barangay::where('name', $barangay)->value('id'), 'street' => '123 Sample Street', 'consented_at' => now(), 'consent_version' => config('tanza.privacy_version')]);
            $resident->forceFill(['verified_at' => $verified ? now() : null])->save();
            $people[] = $user;
        }

        $staff = [];
        foreach (['tanza-id', 'civil-registry', 'business-permit', 'file-report'] as $slug) {
            $staff[$slug] = $this->staff("$slug@example.com", "Sample staff, $slug", Role::Staff, Service::where('slug', $slug)->value('office_id'));
        }
        $this->staff('treasury@example.com', 'Sample Treasury staff', Role::Treasury);
        $this->staff('admin@example.com', 'Sample administrator', Role::Admin);

        if ($people[0]->requests()->exists()) {
            return;
        }
        $send = fn (User $user, string $slug, array $answers) => $workflow->submit($user, Service::where('slug', $slug)->firstOrFail(), $answers, (string) Str::uuid());
        $permit = $send($people[0], 'business-permit', ['application_type' => 'Renewal', 'business_name' => 'Sample Sari-sari Store', 'line_of_business' => 'Retail', 'barangay' => 'Bagtas']);
        $workflow->startReview($permit, $staff['business-permit']);
        $workflow->approve($permit, $staff['business-permit'], 'Approved. Pay the permit fee to continue.', 150000);
        $registry = $send($people[0], 'civil-registry', ['document' => 'Birth certificate', 'full_name_on_the_record' => 'Juan Dela Cruz', 'date_of_event' => '1990-01-15', 'number_of_copies' => '2']);
        $workflow->startReview($registry, $staff['civil-registry']);
        $workflow->returnForFixes($registry, $staff['civil-registry'], 'The ID photo is blurry. Upload a clearer copy.');
        $send($people[1], 'file-report', ['what_is_the_problem' => 'Streetlight', 'barangay' => 'Sahud Ulan', 'street_or_landmark' => 'Near the covered court', 'describe_what_you_saw' => 'Two streetlights are out.']);
        $send($people[1], 'tanza-id', ['application_type' => 'New ID', 'emergency_contact_name' => 'Sample Contact', 'emergency_contact_number' => '09000000001']);

        $amilyar = Service::where('slug', 'amilyar')->firstOrFail();
        foreach (['TD-07-0012345' => 326000, 'TD-07-0099999' => 581250] as $account => $amount) {
            Bill::create(['service_id' => $amilyar->id, 'account_number' => $account, 'period' => '2027', 'label' => $amilyar->name, 'amount_centavos' => $amount, 'due_on' => today()->addDays(60)]);
        }
        Announcement::create(['title' => 'Renew your business permit online', 'topic' => 'Permits', 'body' => 'Sample announcement. Business owners can start their renewal here, upload their documents, and pay without lining up.', 'published_at' => now()->subDays(2)]);
        Announcement::create(['title' => 'Free anti-rabies vaccination for dogs and cats', 'topic' => 'Health', 'body' => 'Sample announcement. Keep pets on a leash or in a carrier when you visit.', 'published_at' => now()->subDays(11)]);
    }

    private function staff(string $email, string $name, Role $role, ?int $officeId = null): User
    {
        $user = User::firstOrCreate(['email' => $email], ['name' => $name, 'password' => 'password', 'role' => $role, 'office_id' => $officeId]);
        $user->forceFill(['email_verified_at' => now(), 'two_factor_secret' => self::TWO_FACTOR_SECRET, 'two_factor_confirmed_at' => now()])->save();

        return $user;
    }
}
