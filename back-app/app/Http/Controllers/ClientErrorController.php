<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Télémétrie : erreurs JavaScript remontées par le front. Sans cela, un crash côté navigateur
 * (PWA mobile surtout) est totalement invisible — on ne voyait que les erreurs back dans laravel.log.
 * Journalisé en WARNING ; passe en alerte si le canal 'slack' est branché (cf. config/logging.php).
 *
 * Endpoint public (les invités plantent aussi) mais throttlé et borné en taille ; dispensé de CSRF
 * (écriture de log sans effet sur des données utilisateur) pour accepter un simple POST/beacon.
 */
class ClientErrorController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'message' => 'required|string',
            'stack'   => 'nullable|string',
            'url'     => 'nullable|string',
        ]);

        Log::warning('[client] ' . Str::limit($data['message'], 500), [
            'url'   => Str::limit($data['url'] ?? (string) $request->headers->get('referer', ''), 300),
            'stack' => Str::limit($data['stack'] ?? '', 4000),
            'ua'    => Str::limit((string) $request->userAgent(), 300),
            'user'  => optional($request->user())->id,
        ]);

        return response()->noContent();
    }
}
