<?php

namespace App\Http\Controllers\My;

use App\Enums\RequestStatus;
use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Models\ServiceRequest;
use Illuminate\Http\Request;

class RequestController extends Controller
{
    public function create(Service $service)
    {
        return $service->acceptsRequests() ? view('my.apply', ['service' => $service, 'request' => null]) : redirect()->route('service', $service);
    }

    public function index(Request $request)
    {
        return view('my.requests', ['requests' => $request->user()->requests()->latest('id')->paginate(20)]);
    }

    public function show(Request $request, string $reference)
    {
        $found = $this->find($request, $reference)->load('history', 'documents', 'bills');

        return view('my.request', ['request' => $found, 'bill' => $found->bills->firstWhere('status', 'unpaid')]);
    }

    public function fix(Request $request, string $reference)
    {
        $found = $this->find($request, $reference);
        abort_unless($found->status === RequestStatus::Returned, 404);

        return view('my.apply', ['service' => $found->service, 'request' => $found]);
    }

    private function find(Request $request, string $reference): ServiceRequest
    {
        return ServiceRequest::visibleTo($request->user())->where('reference', $reference)->firstOrFail();
    }
}
