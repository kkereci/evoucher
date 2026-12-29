<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use LdapRecord\Auth\BindException;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use LdapRecord\Models\ActiveDirectory\User as LdapUser;
use LdapRecord\Container;

class LoginController extends Controller
{
    /**
     * Show the login form.
     */
    public function showLoginForm()
    {
        return view('auth.login');
    }


    /**
     * Handle the LDAP login process.
     */


    public function login(Request $request)
    {

        try {

            $ldapUser = LdapUser::where('sAMAccountName', $request->username)->first();

            if (!$ldapUser) {
                Log::error('LDAP user not found.', ['sAMAccountName' => $request->username]);
                return back()->withErrors(['username' => 'User not found in LDAP.']);
            }


            $ldapUsername = $request->username . '@aleat.dmz';
            $connection = Container::getConnection();
            if ($connection->auth()->attempt($ldapUsername, $request->password)) {

                $user = User::where('eai', $request->username)->first();

                // If user does not exist, create it
                if (!$user) {
                    $user = User::create([
                        'name' => $ldapUser->getFirstAttribute('cn'),
                        'lastname' => $ldapUser->getFirstAttribute('sn'),
                        'email' => strtolower($ldapUser->getFirstAttribute('mail') ?? $request->username . '@noemail.local'),
                        'eai' => $request->username,
                        'password' => bcrypt('defaultPassword'),
                        'is_admin' => 0,
                    ]);
                    Log::info('New user created in database.', ['eai' => $request->username]);
                }

                Auth::guard('web')->login($user, true);
                request()->session()->regenerate();


                return redirect()->intended('/operator/panel');
            } else {
                Log::error('LDAP authentication failed', ['eai' => $ldapUsername]);
                return back()->withErrors(['username' => 'Invalid credentials.']);
            }
        } catch (\Exception $e) {
            Log::error('LDAP Connection Error: ' . $e->getMessage());
            return back()->withErrors(['username' => 'LDAP Authentication failed.']);
        }
    }


    /**
     * Handle logout.
     */
    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }

    /**
     * Determine the redirection path after login.
     */
    protected function redirectTo()
    {
        return '/operator/panel'; // All LDAP users are considered operators
    }
}
