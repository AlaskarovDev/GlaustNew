<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuthLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * «Bu istifadəçi kimi daxil ol»: the platform owner sees the system exactly as one of the company's users does — their company,
 * role and permissions. The session remembers who really is behind it; a bar on every page leads back. Both steps go into the
 * login journal under the owner's name (with the user's email); the user's own last sign-in is not touched.
 */
class ImpersonationController extends Controller
{
    public const KEY = 'impersonator_id';

    public function start(Request $request, int $user, AuthLogger $log): RedirectResponse
    {
        $me = $request->user();
        abort_unless($me->is_super_admin && ! $request->session()->has(self::KEY), 403);
        $target = User::forTenant()->findOrFail($user);
        if ($target->id === $me->id || $target->is_super_admin || ! $target->is_active || $target->invitation_token || $target->company_id === null) {
            return back()->with('error', __('Bu istifadəçi kimi daxil olmaq olmaz.'));
        }

        $log->impersonation($me, $target, 'impersonate');
        Auth::guard('web')->login($target);           // no «remember me»: it ends with this session
        $request->session()->regenerate();
        $request->session()->put(self::KEY, $me->id);
        $request->session()->forget(['analytics.period']);

        return redirect()->route('dashboard')->with('success', __(':v1 kimi daxil oldunuz.', ['v1' => $target->name]));
    }

    public function stop(Request $request, AuthLogger $log): RedirectResponse
    {
        $id = $request->session()->pull(self::KEY);
        $me = $id ? User::query()->whereKey($id)->where('is_super_admin', true)->where('is_active', true)->first() : null;
        abort_unless($me !== null, 403);
        $was = $request->user();

        Auth::guard('web')->login($me);
        $request->session()->regenerate();
        $request->session()->forget(['analytics.period']);
        $log->impersonation($me, $was, 'impersonate_end');

        return redirect()->route($me->company_id ? 'settings.users.index' : 'admin.dashboard')
            ->with('success', __('Öz hesabınıza qayıtdınız.'));
    }
}
