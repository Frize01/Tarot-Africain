<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\AdminUserResource;
use App\Models\{Title, User};
use App\Rewards\TitleService;
use Illuminate\Http\Request;

/** Détenteurs d'un titre : les voir, l'attribuer à un joueur inscrit, le lui retirer. */
class TitleHolderController extends Controller
{
    public function __construct(private readonly TitleService $titles) {}

    /** Les plus récents d'abord. */
    public function index(Title $title)
    {
        return AdminUserResource::collection($title->holders()->orderByPivot('earned_at', 'desc')->limit(200)->get());
    }

    public function store(Request $request, Title $title)
    {
        $data = $request->validate(['user_id' => 'required|integer|exists:users,id']);
        $user = User::findOrFail($data['user_id']);
        abort_if($user->is_guest, 422, 'Un invité ne peut pas recevoir de titre.');

        $this->titles->grant($user, $title);

        return $this->index($title);
    }

    public function destroy(Title $title, User $user)
    {
        $this->titles->revoke($user, $title);

        return $this->index($title);
    }
}
