<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class VerifyEmailController extends Controller
{
    /**
     * Mark the authenticated or signed user's email address as verified.
     */
    public function __invoke(Request $request, string $id, string $hash): RedirectResponse
    {
        $user = User::findOrFail($id);

        if (! hash_equals(sha1($user->getEmailForVerification()), (string) $hash)) {
            abort(403, 'رابط التحقق غير صالح.');
        }

        if ($request->user() && (int) $request->user()->getKey() !== (int) $user->getKey()) {
            abort(403);
        }

        if (! $user->hasVerifiedEmail() && $user->markEmailAsVerified()) {
            event(new Verified($user));
        }

        $frontendUrl = rtrim((string) config('services.frontend_url', 'http://localhost:5173'), '/');

        return redirect()->away("{$frontendUrl}/dashboard?verified=1");
    }
}
