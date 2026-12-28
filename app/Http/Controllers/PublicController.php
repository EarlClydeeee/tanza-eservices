<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use App\Models\Service;
use App\Models\ServiceRequest;
use Illuminate\Http\Request;

class PublicController extends Controller
{
    public function home()
    {
        return view('public.home', ['groups' => Service::orderBy('id')->get()->groupBy('category'), 'news' => Announcement::published()->take(3)->get()]);
    }

    public function services()
    {
        return view('public.services');
    }

    public function service(Service $service)
    {
        $related = Service::where('category', $service->category)->whereKeyNot($service->id)->orderBy('id')->take(4)->get();

        return view('public.service', ['service' => $service->load('office'), 'related' => $related]);
    }

    public function charter()
    {
        return view('public.charter', ['groups' => Service::with('office')->orderBy('id')->get()->groupBy('category')]);
    }

    public function news()
    {
        return view('public.news', ['news' => Announcement::published()->paginate(20)]);
    }

    public function announcement(int $announcement)
    {
        return view('public.announcement', ['item' => Announcement::published()->findOrFail($announcement)]);
    }

    public function track()
    {
        return view('public.track', ['searched' => false, 'found' => null]);
    }

    public function trackResult(Request $request)
    {
        $data = $request->validate(['reference' => 'required|string|max:20'], ['required' => 'Enter your reference number.']);
        // Accept the number with or without dashes, spaces, or capitals.
        $code = preg_replace('/^TZ/', '', preg_replace('/[^A-Z0-9]/', '', strtoupper($data['reference'])));
        $found = ServiceRequest::with('history')->where('reference', 'TZ-'.substr($code, 0, 4).'-'.substr($code, 4))->first();

        return view('public.track', ['searched' => true, 'found' => $found, 'reference' => $data['reference']]);
    }
}
