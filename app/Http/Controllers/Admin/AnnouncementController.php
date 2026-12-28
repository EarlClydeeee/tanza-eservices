<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AnnouncementController extends Controller
{
    public function index()
    {
        return view('admin.announcements', ['news' => Announcement::published()->get()]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['title' => 'required|string|max:160', 'topic' => ['required', Rule::in(config('tanza.topics'))], 'body' => 'required|string|max:5000']);
        $item = Announcement::create($data + ['published_at' => now(), 'user_id' => $request->user()->id]);
        AuditLog::record('announcement.published', 'announcement:'.$item->id, ['title' => $item->title]);

        return back()->with('toast', 'Announcement published.');
    }

    public function destroy(Announcement $announcement)
    {
        $announcement->update(['published_at' => null]);
        AuditLog::record('announcement.unpublished', 'announcement:'.$announcement->id);

        return back()->with('toast', 'Announcement unpublished.');
    }
}
