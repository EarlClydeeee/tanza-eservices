<?php

use App\Enums\RequestStatus;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\RequestWorkflow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->beforeEach(function () {
    $this->withoutVite();
    Storage::fake('local');
})->in('Feature');
pest()->extend(TestCase::class)->in('Unit');

/** Logs in the way a real person ends up: staff sessions carry the two-step mark. */
function actingAsUser(User $user): TestCase
{
    return test()->actingAs($user)->withSession($user->isResident() ? [] : ['two_factor_user' => $user->id]);
}

const ANSWERS = [
    'tanza-id' => ['application_type' => 'New ID', 'emergency_contact_name' => 'Ben', 'emergency_contact_number' => '09171112222'],
    'civil-registry' => ['document' => 'Birth certificate', 'full_name_on_the_record' => 'Ana Santos', 'date_of_event' => '1990-01-15', 'number_of_copies' => '3'],
    'business-permit' => ['application_type' => 'New', 'business_name' => 'Ana Store', 'line_of_business' => 'Retail', 'barangay' => 'Biga'],
    'file-report' => ['what_is_the_problem' => 'Garbage', 'barangay' => 'Biga', 'street_or_landmark' => 'Market', 'describe_what_you_saw' => 'Uncollected'],
];

function submitRequest(string $slug, ?User $user = null): ServiceRequest
{
    return app(RequestWorkflow::class)->submit($user ?? User::factory()->resident()->create(), Service::where('slug', $slug)->firstOrFail(), ANSWERS[$slug], (string) Str::uuid());
}

/** Puts a request directly into a status, skipping the rules. */
function inStatus(string $slug, RequestStatus $status, ?User $user = null): ServiceRequest
{
    $request = submitRequest($slug, $user);
    $request->forceFill(['status' => $status])->save();

    return $request->fresh();
}
