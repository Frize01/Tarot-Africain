<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function register(Request $request)
    {
        $request->validate([
            'firstname' => 'required|string|max:255',
            'lastname' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => 'required|string|min:8',
        ]);

        $fields = [
            'firstname' => $request->firstname,
            'lastname' => $request->lastname,
            'email' => $request->email,
            'password' => Hash::make($request->password),
        ];
        
        // Si un invité est déjà connecté, on transforme son compte en compte inscrit.
        $current = Auth::guard('web')->user();
        if ($current?->is_guest) {
            $current->forceFill($fields + ['is_guest' => false])->save();
            $user = $current;
        } else {
            $user = User::create($fields);
        }

        Auth::login($user);
        // Nouvel identifiant de session après connexion (anti fixation de session)
        $request->session()->regenerate();

        return response()->json([
            'success' => true,
            'user' => $user
        ], 201);
    }

    // Utilisateur de la session courante (401 si la session a expiré)
    public function me(Request $request)
    {
        return response()->json(['user' => $request->user()]);
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => 'required|email',
            'password' => 'required',
        ]);

        // remember_token
        if (!Auth::attempt($credentials, $request->boolean('remember'))) {
            throw ValidationException::withMessages([
                'email' => ['Les identifiants sont incorrects.'],
            ]);
        }

        $request->session()->regenerate();

        return response()->json([
            'success' => true,
            'user' => Auth::user()
        ]);
    }

    // Connexion "invité" : joue sans compte, on ne demande que le prénom.
    public function guest(Request $request)
    {
        $data = $request->validate([
            'firstname' => 'required|string|max:255',
        ]);

        $user = User::create([
            'firstname' => $data['firstname'],
            'lastname'  => null,
            'email'     => null,
            'password'  => null,
            'is_guest'  => true,
        ]);

        // « Se souvenir de moi » : un invité n'a pas de mot de passe. Sans ce cookie, il perdrait
        // son identité (et ses parties en cours) dès que sa session expire.
        Auth::login($user, true);
        $request->session()->regenerate();

        return response()->json([
            'success' => true,
            'user' => $user,
        ], 201);
    }

    public function logout(Request $request)
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['success' => true]);
    }
}
