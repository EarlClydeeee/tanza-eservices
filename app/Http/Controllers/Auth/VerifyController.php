<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\VerificationCode;
use App\Services\ContactVerifier;
use Illuminate\Http\Request;

class VerifyController extends Controller
{
    public function show(Request $request)
    {
        if ($request->user()->hasVerifiedContact() && ! $request->has('channel')) {
            return redirect('/my');
        }

        return view('auth.verify', ['pending' => VerificationCode::where('user_id', $request->user()->id)->first()]);
    }

    public function send(Request $request, ContactVerifier $verifier)
    {
        $data = $request->validate(['channel' => 'required|in:email,sms']);
        $verifier->send($request->user(), $data['channel']);

        return redirect()->route('verify', ['channel' => $data['channel']])->with('toast', 'We sent a new code.');
    }

    public function check(Request $request, ContactVerifier $verifier)
    {
        $data = $request->validate(['code' => 'required|digits:6'], ['code.*' => 'Enter the 6-digit code.']);
        if (! $verifier->check($request->user(), $data['code'])) {
            return back()->withErrors(['code' => 'That code is wrong or has expired. Check it, or send a new one.']);
        }

        return redirect()->intended('/my')->with('toast', 'Your contact details are confirmed.');
    }
}
